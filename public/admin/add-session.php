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
    'frequency' => isset($_POST['frequency']) ? post_str('frequency') : 'once',
    'weekdays' => is_array($_POST['weekdays'] ?? null) ? $_POST['weekdays'] : [],
];
$date = parse_date($values['date']);
$time = parse_time($values['time']);
$frequency = $values['frequency'];
$weekdays = schedule_weekday_mask($values['weekdays']);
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
} elseif (!in_array($frequency, ['once', 'daily', 'weekly'], true)) {
    $error = 'Please choose how often this session runs.';
} elseif ($frequency === 'weekly' && $weekdays === 0) {
    $error = 'Please select at least one weekday for the weekly schedule.';
} elseif ($frequency === 'once' && $date === today() && $time < date('H:i:s')) {
    $error = 'That time has already passed today.';
}

if ($error !== null) {
    flash_set('session_form', ['values' => $values, 'error' => $error]);
    redirect('schedule.php?action=add-session');
}

if ($frequency === 'once') {
    db_exec('INSERT INTO schedules (doctor_id, title, schedule_date, schedule_time, maximum_patients) VALUES (?, ?, ?, ?, ?)',
        'isssi', [$values['doctor_id'], $values['title'], $date, $time, $maximum_patients]);
} else {
    create_recurring_schedule($values['doctor_id'], $values['title'], $date, $time, $maximum_patients, $frequency,
        $frequency === 'weekly' ? $weekdays : 0);
    flash_set('schedule_notice', 'Recurring schedule added. Sessions open for booking up to ' . RECURRING_BOOKING_DAYS . ' days at a time.');
    redirect('schedule-series.php');
}

flash_set('session_title', $values['title']);
redirect('schedule.php?action=session-added');
