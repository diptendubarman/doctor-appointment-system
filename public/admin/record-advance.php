<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();

$error = post_str('payment_received') === '1'
    ? record_advance_payment(ROLE_ADMIN, post_int('appointment_id'))
    : 'Confirm that the full advance payment was received before issuing a token.';
flash_set('consultation_notice', [
    'error' => $error !== null,
    'message' => $error ?? 'Advance payment recorded and token issued.',
]);
redirect('appointment.php');
