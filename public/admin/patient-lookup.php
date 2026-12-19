<?php
require_once __DIR__ . '/../../app/bootstrap.php';
/**
 * Patient type-ahead for the "Add New Appointment" popup (JSON).
 * Returns up to 10 patients whose name, email or mobile number matches ?q=.
 */


header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$email = $_SESSION['user'] ?? '';
if ($email === '' || ($_SESSION['user_type'] ?? '') !== ROLE_ADMIN || load_account(ROLE_ADMIN, $email) === null) {
    http_response_code(401);
    echo json_encode(['patients' => []]);
    exit;
}

// The session is only read here; release it so other requests are not held up.
session_write_close();

$q = mb_substr(get_str('q'), 0, SEARCH_MAX_LENGTH);
$patients = [];
if ($q !== '') {
    $like = '%' . like_escape($q) . '%';
    foreach (db_all(
        'SELECT patient_id, patient_name, patient_email FROM patients
         WHERE patient_name LIKE ? OR patient_email LIKE ? OR patient_phone_number LIKE ?
         ORDER BY patient_name LIMIT 10',
        'sss',
        [$like, $like, $like]
    ) as $row) {
        $patients[] = ['patient_id' => (int) $row['patient_id'], 'label' => patient_label($row)];
    }
}

echo json_encode(['patients' => $patients], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
