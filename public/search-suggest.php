<?php
require_once __DIR__ . '/../app/bootstrap.php';
/**
 * Live suggestions for the global search box (JSON).
 * Uses the logged-in user's role, so each role only sees what it can open.
 */


header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$email = $_SESSION['user'] ?? '';
$role = $_SESSION['user_type'] ?? '';
$account = in_array($role, [ROLE_ADMIN, ROLE_DOCTOR, ROLE_PATIENT], true) && $email !== ''
    ? load_account($role, $email)
    : null;

if ($account === null) {
    http_response_code(401);
    echo json_encode(['groups' => []]);
    exit;
}

// The session is only read here; release it so other requests are not held up.
session_write_close();

echo json_encode(
    ['groups' => search_all($role, $account, get_str('q'), 5)],
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
);
