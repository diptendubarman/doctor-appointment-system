<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();

db_exec('DELETE FROM appointments WHERE consultation_status = \'scheduled\' AND appointment_id = ?
    AND NOT EXISTS (SELECT 1 FROM payments WHERE payments.appointment_id = appointments.appointment_id AND payments.payment_status = \'paid\')', 'i', [post_int('id')]);

redirect('appointment.php');
