<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();
$error = post_str('payment_received') === '1'
    ? collect_appointment_payment(ROLE_ADMIN, post_int('appointment_id'))
    : 'Confirm that the payment was received before marking it paid.';
flash_set('consultation_notice', ['error' => $error !== null, 'message' => $error ?? 'Payment collection recorded.']);
$destination = in_array(post_str('return_to'), ['today.php', 'appointment.php', 'payments.php'], true) ? post_str('return_to') : 'payments.php';
redirect($destination);
