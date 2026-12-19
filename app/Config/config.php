<?php
/**
 * Application configuration.
 *
 * Settings that differ per server (database, HTTPS behind a proxy) come from
 * environment variables, or from a .env file in the project root (copy `env`
 * to `.env`). Real environment variables win over .env. When neither is set,
 * the XAMPP/WAMP defaults below are used.
 */

// Paths (CodeIgniter-style): project root, app/ and the public web root.
define('ROOTPATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
define('APPPATH', ROOTPATH . 'app' . DIRECTORY_SEPARATOR);
define('FCPATH', ROOTPATH . 'public' . DIRECTORY_SEPARATOR);

load_env_file(ROOTPATH . '.env');

define('APP_NAME', 'AppointTo');
define('APP_TAGLINE', 'Online Doctor Appointments');

// Indian Standard Time (UTC+05:30). Only the app runs in IST; the database keeps its own timezone.
define('APP_TIMEZONE', 'Asia/Kolkata');

// Consultation fees, in Indian Rupees (INR). Each doctor has their own fee (doctors.consultation_fee);
// this is only the amount pre-filled when adding a new doctor.
define('DEFAULT_CONSULTATION_FEE_INR', 500);
define('MAX_CONSULTATION_FEE_INR', 100000);

// Minimum length for any new password.
define('PASSWORD_MIN_LENGTH', 8);

define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASSWORD', env('DB_PASSWORD', ''));
define('DB_NAME', env('DB_NAME', 'appointto'));
define('DB_PORT', (int) env('DB_PORT', '3306'));

// Set to 1 only when the app runs behind a reverse proxy / load balancer that ends HTTPS
// and sends X-Forwarded-Proto: then session cookies are still marked Secure.
define('APP_TRUST_PROXY', env('APP_TRUST_PROXY', '0') === '1');

define('PAGE_SIZE', 10);

date_default_timezone_set(APP_TIMEZONE);

/** An environment setting: real environment variable first, then .env, then $default. */
function env(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false) {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    }
    return is_string($value) ? $value : $default;
}

/**
 * Reads KEY=value lines from a .env file into $_ENV (without overriding real
 * environment variables). Blank lines and # comments are ignored; values may be quoted.
 */
function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (strncmp($key, 'export ', 7) === 0) {
            $key = trim(substr($key, 7));
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $key) || getenv($key) !== false) {
            continue;
        }
        $quoted = strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0];
        if ($quoted) {
            $value = substr($value, 1, -1);
        } elseif (($hash = strpos($value, ' #')) !== false) {
            $value = rtrim(substr($value, 0, $hash)); // trailing comment
        }
        $_ENV[$key] = $value;
    }
}
