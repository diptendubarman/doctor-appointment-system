<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();

$values = [
    'title' => post_str('title'),
    'doctor_id' => post_int('doctor_id'),
    'maximum_patients' => post_str('maximum_patients'),
    'date' => post_str('date'),
    'time' => post_str('time'),
];
$date = parse_date($values['date']);
$time = parse_time($values['time']);
$maximum_patients = ctype_digit($values['maximum_patients']) ? (int) $values['maximum_patients'] : 0;

$error = null;
if ($values['title'] === '' || mb_strlen($values['title']) > 255) {
    $error = 'Please enter a session title.';
} elseif (!db_value('SELECT COUNT(*) FROM doctors WHERE doctor_id = ?', 'i', [$values['doctor_id']])) {
    $error = 'Please choose a doctor.';
} elseif ($maximum_patients < 1 || $maximum_patients > 500) {
    $error = 'The maximum number of patients must be between 1 and 500.';
} elseif ($date === null || $date < today()) {
    $error = 'Please choose a session date from today onwards.';
} elseif ($time === null) {
    $error = 'Please enter a valid session time.';
} elseif ($date === today() && $time < date('H:i:s')) {
    $error = 'That time has already passed today.';
}

if ($error !== null) {
    flash_set('session_form', ['values' => $values, 'error' => $error]);
    redirect('schedule.php?action=add-session');
}

db_exec(
    'INSERT INTO schedules (doctor_id, title, schedule_date, schedule_time, maximum_patients) VALUES (?, ?, ?, ?, ?)',
    'isssi',
    [$values['doctor_id'], $values['title'], $date, $time, $maximum_patients]
);

flash_set('session_title', $values['title']);
redirect('schedule.php?action=session-added');
