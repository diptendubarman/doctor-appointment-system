<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
require_post_with_csrf();

$schedule_id = post_int('schedule_id');

[$appointment_number, $error, $fee] = book_session($account['id'], $schedule_id);

if ($error !== null) {
    flash_set('booking_error', str_replace('This patient has', 'You have', $error));
    redirect('booking.php?id=' . $schedule_id);
}

flash_set('booked_number', $appointment_number);
flash_set('booked_fee', $fee);
redirect('appointment.php?action=booking-added');
