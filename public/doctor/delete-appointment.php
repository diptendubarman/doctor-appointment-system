<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
require_post_with_csrf();

// A doctor may only cancel appointments in their own sessions.
db_exec(
    'DELETE appointments FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
     WHERE appointments.consultation_status = \'scheduled\' AND appointments.appointment_id = ? AND schedules.doctor_id = ?
       AND NOT EXISTS (SELECT 1 FROM payments WHERE payments.appointment_id = appointments.appointment_id AND payments.payment_status = \'paid\')',
    'ii',
    [post_int('id'), $account['id']]
);

redirect('appointment.php');
