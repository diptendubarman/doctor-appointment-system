<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
require_post_with_csrf();

// Patients may only cancel their own upcoming bookings.
db_exec(
    'DELETE appointments FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
     WHERE appointments.consultation_status = \'scheduled\' AND appointments.appointment_id = ? AND appointments.patient_id = ? AND schedules.schedule_date >= ?
       AND NOT EXISTS (SELECT 1 FROM payments WHERE payments.appointment_id = appointments.appointment_id AND payments.payment_status = \'paid\')',
    'iis',
    [post_int('id'), $account['id'], today()]
);

redirect('appointment.php');
