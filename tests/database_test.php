<?php

/**
 * Fresh-schema integration test.
 * Requires a development MySQL/MariaDB server with CREATE/DROP DATABASE privileges.
 * Run: php tests/database_test.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('TEST_DB_PORT') ?: 3306);
$user = getenv('TEST_DB_USER') ?: 'root';
$password = getenv('TEST_DB_PASSWORD') ?: '';
$root = dirname(__DIR__);
$server = new mysqli($host, $user, $password, '', $port);
$name = 'appointto_test_' . bin2hex(random_bytes(6));
$server->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

function check_database(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function run_cli(string $root, array $arguments): string
{
    $process = proc_open(array_merge([PHP_BINARY], $arguments), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    check_database(proc_close($process) === 0, 'CLI failed: ' . $output);
    return $output;
}

try {
    foreach (['DB_HOST' => $host, 'DB_PORT' => (string) $port, 'DB_USER' => $user, 'DB_PASSWORD' => $password, 'DB_NAME' => $name] as $key => $value) {
        putenv("$key=$value");
    }
    $db = new mysqli($host, $user, $password, $name, $port);
    $db->set_charset('utf8mb4');

    check_database(strpos(run_cli($root, [$root . '/bin/migrate.php', 'up']), 'migration(s) applied') !== false, 'Fresh migration did not run');
    check_database(strpos(run_cli($root, [$root . '/bin/migrate.php', 'up']), 'up to date') !== false, 'Second migration run was not idempotent');
    run_cli($root, [$root . '/bin/seed.php', 'init']);
    run_cli($root, [$root . '/bin/seed.php', 'init']);
    run_cli($root, [$root . '/bin/seed.php', 'demo', '--doctors=2', '--patients=4', '--sessions-per-doctor=2', '--appointments-per-session=2']);

    $expected = [
        'admins' => ['administrator_email', 'administrator_password_hash'],
        'web_users' => ['email', 'user_type'],
        'specialties' => ['specialty_id', 'specialty_name'],
        'doctors' => ['doctor_id', 'doctor_email', 'doctor_name', 'doctor_password_hash', 'medical_registration_number', 'doctor_phone_number', 'specialty_id', 'consultation_fee'],
        'patients' => ['patient_id', 'patient_email', 'patient_name', 'patient_password_hash', 'patient_address', 'aadhaar_number', 'date_of_birth', 'patient_phone_number'],
        'schedules' => ['schedule_id', 'doctor_id', 'title', 'schedule_date', 'schedule_time', 'maximum_patients', 'series_id', 'is_active'],
        'schedule_series' => ['series_id', 'doctor_id', 'title', 'start_date', 'schedule_time', 'maximum_patients', 'frequency', 'weekdays', 'is_active', 'generated_through'],
        'appointments' => ['appointment_id', 'patient_id', 'appointment_number', 'schedule_id', 'booking_date', 'consultation_fee', 'consultation_status', 'consultation_completed_at'],
        'payments' => ['payment_id', 'appointment_id', 'doctor_id', 'payment_amount', 'payment_status', 'payment_created_at', 'payment_collected_at'],
        'schema_migrations' => ['version', 'name', 'checksum', 'applied_at', 'execution_milliseconds'],
    ];
    $tables = array_column($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM), 0);
    check_database(count($tables) === count($expected), 'Unexpected tables');
    foreach ($expected as $table => $columns) {
        check_database(in_array($table, $tables, true), "Missing table $table");
        $actual = array_column($db->query("SHOW COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC), 'Field');
        check_database($actual === $columns, "Unexpected columns in $table");
    }
    check_database((int) $db->query('SELECT COUNT(*) FROM specialties')->fetch_row()[0] === 46, 'Init specialties');
    check_database((int) $db->query("SELECT COUNT(*) FROM admins WHERE administrator_email = 'admin@appointto.com'")->fetch_row()[0] === 1, 'Init admin');
    check_database((int) $db->query("SELECT COUNT(*) FROM doctors WHERE doctor_email = 'doctor@appointto.com'")->fetch_row()[0] === 1, 'Init doctor');
    check_database((int) $db->query("SELECT COUNT(*) FROM patients WHERE patient_email = 'patient@appointto.com'")->fetch_row()[0] === 1, 'Init patient');
    check_database((int) $db->query('SELECT COUNT(*) FROM doctors')->fetch_row()[0] === 3, 'Demo doctor count');
    check_database((int) $db->query('SELECT COUNT(*) FROM doctors WHERE doctor_id = 2')->fetch_row()[0] === 1, 'Demo doctor id');
    check_database((int) $db->query('SELECT COUNT(*) FROM patients')->fetch_row()[0] === 5, 'Demo patient count');
    check_database((int) $db->query('SELECT COUNT(*) FROM schedules')->fetch_row()[0] === 4, 'Demo schedule count');
    check_database((int) $db->query('SELECT COUNT(*) FROM appointments')->fetch_row()[0] === 8, 'Demo appointment count');
    check_database((int) $db->query('SELECT COUNT(*) FROM schedules WHERE series_id IS NULL AND is_active = 1')->fetch_row()[0] === 4, 'One-time sessions are active by default');
    check_database((int) $db->query('SELECT COUNT(*) FROM schema_migrations')->fetch_row()[0] === 2, 'Both migrations are recorded');
    $db->close();

    require $root . '/app/Config/config.php';
    require APPPATH . 'Helpers/app_helper.php';
    require APPPATH . 'Helpers/schedule_helper.php';
    require APPPATH . 'Helpers/layout_helper.php';
    require APPPATH . 'Helpers/accounts_helper.php';
    require APPPATH . 'Helpers/search_helper.php';
    require APPPATH . 'Helpers/consultation_helper.php';
    require APPPATH . 'Helpers/payment_helper.php';
    $database = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, DB_PORT);
    $database->set_charset('utf8mb4');
    require $root . '/tests/consultation_workflow_checks.php';
    $consultations = check_consultation_workflow();
    check_database($consultations['httpOwn'] > 0, 'Workflow created a test booking');
    require $root . '/tests/recurring_schedule_checks.php';
    check_recurring_schedules();

    foreach ([ROLE_ADMIN => 'admin@appointto.com', ROLE_DOCTOR => 'doctor@appointto.com', ROLE_PATIENT => 'patient@appointto.com'] as $role => $email) {
        check_database(load_account($role, $email) !== null, "Account lookup for $role");
    }
    echo "Fresh migration, seeder, recurring schedule and application workflow checks passed.\n";
} finally {
    $server->query("DROP DATABASE IF EXISTS `$name`");
    $server->close();
}
