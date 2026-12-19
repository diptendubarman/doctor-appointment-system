<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
require_post_with_csrf();

$schedule_id = post_int('id');

// A doctor may only cancel their own sessions.
if (db_value('SELECT COUNT(*) FROM schedules WHERE schedule_id = ? AND doctor_id = ?', 'ii', [$schedule_id, $account['id']])) {
    delete_session($schedule_id);
}

redirect('schedule.php');
