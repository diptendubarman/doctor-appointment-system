<?php

/**
 * Database connection.
 *
 * Credentials come from app/Config/config.php, which reads the DB_HOST, DB_USER,
 * DB_PASSWORD, DB_NAME and DB_PORT environment variables (see docker-compose.yml)
 * and falls back to XAMPP defaults (localhost / root / no password / appointto).
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $database = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, DB_PORT);
    $database->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('AppointTo database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Could not connect to the database. Please check the database settings and try again later.');
}
