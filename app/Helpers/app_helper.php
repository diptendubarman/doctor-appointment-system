<?php

/**
 * Shared helpers: database access, authentication, CSRF protection,
 * output escaping, validation and Indian formatting.
 */

const ROLE_ADMIN = 'a';
const ROLE_DOCTOR = 'd';
const ROLE_PATIENT = 'p';

/* ------------------------------------------------------------------ */
/* Session                                                             */
/* ------------------------------------------------------------------ */

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Whether this request came over HTTPS (directly, or via a trusted proxy: see APP_TRUST_PROXY). */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return APP_TRUST_PROXY && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/* ------------------------------------------------------------------ */
/* Output                                                              */
/* ------------------------------------------------------------------ */

/** Escape a value for safe HTML output. */
function h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Shorten a value to $length characters and escape it. */
function hs($value, int $length): string
{
    $value = (string) ($value ?? '');
    if (mb_strlen($value) > $length) {
        $value = mb_substr($value, 0, max(1, $length - 1)) . '…';
    }
    return h($value);
}

/** Display a token number, or identify a booking that has no token yet. */
function appointment_token_label($number): string
{
    return $number === null ? 'General appointment' : 'Token #' . (int) $number;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/* ------------------------------------------------------------------ */
/* Database                                                            */
/* ------------------------------------------------------------------ */

function db(): mysqli
{
    global $database;
    return $database;
}

/**
 * Run a prepared statement. $types uses mysqli letters: s (string), i (int), d (float).
 */
function db_query(string $sql, string $types = '', array $params = []): mysqli_stmt
{
    $stmt = db()->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

/** Fetch all rows as associative arrays. */
function db_all(string $sql, string $types = '', array $params = []): array
{
    $result = db_query($sql, $types, $params)->get_result();
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

/** Fetch a single row, or null. */
function db_one(string $sql, string $types = '', array $params = []): ?array
{
    $rows = db_all($sql, $types, $params);
    return $rows[0] ?? null;
}

/** Fetch the first column of the first row, or null. */
function db_value(string $sql, string $types = '', array $params = [])
{
    $row = db_one($sql, $types, $params);
    return $row === null ? null : reset($row);
}

/** Run an INSERT/UPDATE/DELETE and return the number of affected rows. */
function db_exec(string $sql, string $types = '', array $params = []): int
{
    return db_query($sql, $types, $params)->affected_rows;
}

/* ------------------------------------------------------------------ */
/* Authentication                                                      */
/* ------------------------------------------------------------------ */

/** Dashboard URL (relative to the site root) for a user type. */
function dashboard_for(string $role): string
{
    switch ($role) {
        case ROLE_ADMIN:
            return 'admin/index.php';
        case ROLE_DOCTOR:
            return 'doctor/index.php';
        case ROLE_PATIENT:
            return 'patient/index.php';
    }
    return 'login.php';
}

/** Look up the account row for an email and role. */
function load_account(string $role, string $email): ?array
{
    switch ($role) {
        case ROLE_ADMIN:
            $row = db_one('SELECT administrator_email FROM admins WHERE administrator_email = ?', 's', [$email]);
            return $row ? ['id' => 0, 'name' => 'Administrator', 'email' => $row['administrator_email']] : null;
        case ROLE_DOCTOR:
            $row = db_one('SELECT * FROM doctors WHERE doctor_email = ?', 's', [$email]);
            return $row ? $row + ['id' => (int) $row['doctor_id'], 'name' => $row['doctor_name'], 'email' => $row['doctor_email']] : null;
        case ROLE_PATIENT:
            $row = db_one('SELECT * FROM patients WHERE patient_email = ?', 's', [$email]);
            return $row ? $row + ['id' => (int) $row['patient_id'], 'name' => $row['patient_name'], 'email' => $row['patient_email']] : null;
    }
    return null;
}

/**
 * Stop unless the visitor is logged in with the given role. Returns the account row.
 * Every protected page lives one folder below the site root, so ../login.php is correct.
 */
function require_role(string $role): array
{
    $email = $_SESSION['user'] ?? '';
    $type = $_SESSION['user_type'] ?? '';

    if ($email === '' || $type !== $role) {
        redirect('../login.php');
    }

    $account = load_account($role, $email);
    if ($account === null) {
        // The account was deleted or changed while the session was open.
        logout_user();
        redirect('../login.php');
    }
    return $account;
}

function login_user(string $email, string $role): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = $email;
    $_SESSION['user_type'] = $role;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/* ------------------------------------------------------------------ */
/* Passwords                                                           */
/* ------------------------------------------------------------------ */

function is_password_hash(?string $stored): bool
{
    if ($stored === null || $stored === '') {
        return false;
    }
    $info = password_get_info($stored);
    return !empty($info['algo']);
}

/**
 * Check a password against the stored value. Older databases stored plain text;
 * those still work here and are upgraded to a hash on the next successful login.
 */
function password_matches(string $input, ?string $stored): bool
{
    if ($stored === null || $stored === '') {
        return false;
    }
    if (is_password_hash($stored)) {
        return password_verify($input, $stored);
    }
    return hash_equals($stored, $input);
}

function password_should_upgrade(?string $stored): bool
{
    return !is_password_hash($stored) || password_needs_rehash($stored, PASSWORD_DEFAULT);
}

function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Validate a new password and its confirmation. Returns an error message or null.
 */
function password_error(string $password, string $confirm): ?string
{
    if ($password !== $confirm) {
        return 'The passwords do not match. Please re-enter them.';
    }
    if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'The password must be at least ' . PASSWORD_MIN_LENGTH . ' characters long.';
    }
    return null;
}

/* ------------------------------------------------------------------ */
/* CSRF protection                                                     */
/* ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

/** Stop unless this is a POST request carrying a valid CSRF token. */
function require_post_with_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('This action must be submitted from the form.');
    }
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        exit('Your form has expired. Please go back, reload the page and try again.');
    }
}

/* ------------------------------------------------------------------ */
/* Flash messages (shown once after a redirect)                        */
/* ------------------------------------------------------------------ */

function flash_set(string $key, $value): void
{
    $_SESSION['flash'][$key] = $value;
}

function flash_get(string $key, $default = null)
{
    $value = $_SESSION['flash'][$key] ?? $default;
    unset($_SESSION['flash'][$key]);
    return $value;
}

/* ------------------------------------------------------------------ */
/* Request input                                                       */
/* ------------------------------------------------------------------ */

function post_str(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function get_str(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function get_int(string $key): int
{
    $value = $_GET[$key] ?? '';
    return is_string($value) && ctype_digit($value) ? (int) $value : 0;
}

function post_int(string $key): int
{
    $value = $_POST[$key] ?? '';
    return is_string($value) && ctype_digit($value) ? (int) $value : 0;
}

/* ------------------------------------------------------------------ */
/* Pagination                                                          */
/* ------------------------------------------------------------------ */

/**
 * The current page of a list of $total rows, from ?page= (clamped to the last page).
 * Returns ['page', 'pages', 'total', 'limit', 'offset']; pass it to sql_limit() and pagination_bar().
 */
function paginate(int $total, int $perPage = PAGE_SIZE): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, get_int('page')), $pages);
    return ['page' => $page, 'pages' => $pages, 'total' => $total, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage];
}

/** " LIMIT n OFFSET m" for a paginate() result (both are integers, so safe to append). */
function sql_limit(array $pager): string
{
    return ' LIMIT ' . (int) $pager['limit'] . ' OFFSET ' . (int) $pager['offset'];
}

/* ------------------------------------------------------------------ */
/* Dates, times and money (Indian conventions)                         */
/* ------------------------------------------------------------------ */

function today(): string
{
    return date('Y-m-d');
}

/** 2026-12-18 -> 18-12-2026 */
function fmt_date(?string $ymd): string
{
    if (!$ymd) {
        return '';
    }
    $date = DateTime::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
    return $date ? $date->format('d-m-Y') : $ymd;
}

/** 18:00:00 -> 06:00 PM */
function fmt_time(?string $time): string
{
    if (!$time) {
        return '';
    }
    $ts = strtotime($time);
    return $ts === false ? $time : date('h:i A', $ts);
}

/**
 * Parse a date typed by a user. Accepts DD-MM-YYYY, DD/MM/YYYY, DD.MM.YYYY and YYYY-MM-DD.
 * Returns YYYY-MM-DD or null.
 */
function parse_date(string $input): ?string
{
    $input = trim($input);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $input, $m)) {
        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', $input, $m)) {
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } else {
        return null;
    }
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}

function parse_time(string $input): ?string
{
    return preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', trim($input)) ? substr(trim($input), 0, 5) . ':00' : null;
}

/**
 * A consultation fee typed in a form ("500", "1,200", "₹750.50") -> "750.50",
 * or null if it is not an amount from 0 to MAX_CONSULTATION_FEE_INR with at most 2 decimals.
 */
function normalize_fee(string $input): ?string
{
    $value = str_replace([',', ' ', '₹'], '', trim($input));
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value) || (float) $value > MAX_CONSULTATION_FEE_INR) {
        return null;
    }
    return number_format((float) $value, 2, '.', '');
}

/** A consultation fee for display: ₹500.00, or "Free" for 0. */
function fmt_fee($amount): string
{
    return (float) $amount > 0 ? fmt_inr((float) $amount) : 'Free';
}

/** Format an amount in rupees with Indian digit grouping: 125000 -> ₹1,25,000.00 */
function fmt_inr(float $amount): string
{
    $rupees = (int) floor($amount);
    $paise = (int) round(($amount - $rupees) * 100);
    $digits = (string) $rupees;
    if (strlen($digits) > 3) {
        $lastThree = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $digits = $rest . ',' . $lastThree;
    }
    return '₹' . $digits . '.' . sprintf('%02d', $paise);
}

/* ------------------------------------------------------------------ */
/* Indian mobile numbers                                               */
/* ------------------------------------------------------------------ */

/**
 * Normalise an Indian mobile number to its 10 digits (e.g. "+91 98765-43210" -> "9876543210").
 * Returns null if it is not a valid Indian mobile number.
 */
function normalize_mobile(string $input): ?string
{
    $digits = preg_replace('/[\s\-().]/', '', $input);
    $digits = preg_replace('/^(\+91|0091|91(?=\d{10}$)|0(?=\d{10}$))/', '', $digits);
    return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : null;
}

/** 9876543210 -> +91 98765 43210 */
function fmt_mobile(?string $number): string
{
    $number = (string) $number;
    if (preg_match('/^[6-9]\d{9}$/', $number)) {
        return '+91 ' . substr($number, 0, 5) . ' ' . substr($number, 5);
    }
    return $number;
}

/* ------------------------------------------------------------------ */
/* Aadhaar (patients, optional)                                        */
/* ------------------------------------------------------------------ */

/** Verhoeff checksum, used by UIDAI for the last digit of every Aadhaar number. */
function verhoeff_valid(string $digits): bool
{
    static $d = [
        [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
        [1, 2, 3, 4, 0, 6, 7, 8, 9, 5],
        [2, 3, 4, 0, 1, 7, 8, 9, 5, 6],
        [3, 4, 0, 1, 2, 8, 9, 5, 6, 7],
        [4, 0, 1, 2, 3, 9, 5, 6, 7, 8],
        [5, 9, 8, 7, 6, 0, 4, 3, 2, 1],
        [6, 5, 9, 8, 7, 1, 0, 4, 3, 2],
        [7, 6, 5, 9, 8, 2, 1, 0, 4, 3],
        [8, 7, 6, 5, 9, 3, 2, 1, 0, 4],
        [9, 8, 7, 6, 5, 4, 3, 2, 1, 0],
    ];
    static $p = [
        [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
        [1, 5, 7, 6, 2, 8, 3, 0, 9, 4],
        [5, 8, 0, 3, 7, 9, 6, 1, 4, 2],
        [8, 9, 1, 6, 0, 4, 3, 5, 2, 7],
        [9, 4, 5, 3, 1, 2, 6, 8, 7, 0],
        [4, 2, 8, 6, 5, 7, 3, 9, 0, 1],
        [2, 7, 9, 3, 8, 0, 6, 4, 1, 5],
        [7, 0, 4, 6, 9, 1, 3, 2, 5, 8],
    ];
    $check = 0;
    foreach (array_reverse(str_split($digits)) as $i => $digit) {
        $check = $d[$check][$p[$i % 8][(int) $digit]];
    }
    return $check === 0;
}

/**
 * Normalise an Aadhaar number to 12 digits. Returns '' for an empty input
 * (Aadhaar is optional) and null when the number is invalid.
 */
function normalize_aadhaar(string $input): ?string
{
    $digits = preg_replace('/[\s\-]/', '', $input);
    if ($digits === '') {
        return '';
    }
    if (!preg_match('/^[2-9]\d{11}$/', $digits) || !verhoeff_valid($digits)) {
        return null;
    }
    return $digits;
}

/** Show only the last four digits, as UIDAI requires: XXXX XXXX 1234 */
function mask_aadhaar(?string $number): string
{
    $number = (string) $number;
    if ($number === '') {
        return 'Not provided';
    }
    if (preg_match('/^\d{12}$/', $number)) {
        return 'XXXX XXXX ' . substr($number, -4);
    }
    return $number;
}

/* ------------------------------------------------------------------ */
/* Doctors                                                             */
/* ------------------------------------------------------------------ */

/** Medical council registration number, e.g. "DMC/R/12345" or "MMC-2015-0789". */
function normalize_registration_no(string $input): ?string
{
    $value = strtoupper(preg_replace('/\s+/', '', $input));
    return preg_match('#^[A-Z0-9][A-Z0-9/\-.]{2,29}$#', $value) ? $value : null;
}

function specialty_options(?int $selected = null): string
{
    $html = '';
    foreach (db_all('SELECT specialty_id, specialty_name FROM specialties ORDER BY specialty_name ASC') as $row) {
        $isSelected = $selected !== null && (int) $row['specialty_id'] === $selected ? ' selected' : '';
        $html .= '<option value="' . (int) $row['specialty_id'] . '"' . $isSelected . '>' . h($row['specialty_name']) . '</option>';
    }
    return $html;
}

function doctor_options(?int $selected = null): string
{
    $html = '';
    foreach (db_all('SELECT doctor_id, doctor_name FROM doctors ORDER BY doctor_name ASC') as $row) {
        $isSelected = $selected !== null && (int) $row['doctor_id'] === $selected ? ' selected' : '';
        $html .= '<option value="' . (int) $row['doctor_id'] . '"' . $isSelected . '>' . h($row['doctor_name']) . '</option>';
    }
    return $html;
}

/** Is this email already used by any account? Optionally ignore one email (the current one). */
function email_taken(string $email, ?string $ignoreEmail = null): bool
{
    if ($ignoreEmail !== null && strcasecmp($email, $ignoreEmail) === 0) {
        return false;
    }
    return db_value('SELECT COUNT(*) FROM web_users WHERE email = ?', 's', [$email]) > 0;
}

/**
 * Delete a doctor together with their sessions and the appointments in them.
 */
function delete_doctor(int $doctor_id): void
{
    $doctor = db_one('SELECT doctor_email FROM doctors WHERE doctor_id = ?', 'i', [$doctor_id]);
    if ($doctor === null) {
        return;
    }
    db()->begin_transaction();
    try {
        db_exec('DELETE appointments FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id WHERE schedules.doctor_id = ?', 'i', [$doctor_id]);
        db_exec('DELETE FROM schedules WHERE doctor_id = ?', 'i', [$doctor_id]);
        db_exec('DELETE FROM doctors WHERE doctor_id = ?', 'i', [$doctor_id]);
        db_exec('DELETE FROM web_users WHERE email = ?', 's', [$doctor['doctor_email']]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }
}

/**
 * Delete a session together with the appointments booked in it.
 */
function delete_session(int $schedule_id): void
{
    db()->begin_transaction();
    try {
        db_exec('DELETE FROM appointments WHERE schedule_id = ?', 'i', [$schedule_id]);
        db_exec('DELETE FROM schedules WHERE schedule_id = ?', 'i', [$schedule_id]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }
}

/**
 * Delete a patient together with their appointments.
 */
function delete_patient(int $patient_id): void
{
    $patient = db_one('SELECT patient_email FROM patients WHERE patient_id = ?', 'i', [$patient_id]);
    if ($patient === null) {
        return;
    }
    db()->begin_transaction();
    try {
        db_exec('DELETE FROM appointments WHERE patient_id = ?', 'i', [$patient_id]);
        db_exec('DELETE FROM patients WHERE patient_id = ?', 'i', [$patient_id]);
        db_exec('DELETE FROM web_users WHERE email = ?', 's', [$patient['patient_email']]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }
}

/** Escape LIKE wildcards in a search keyword. */
function like_escape(string $value): string
{
    return addcslashes($value, '\\%_');
}
