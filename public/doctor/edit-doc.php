<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
require_post_with_csrf();

// Doctors can only edit their own account.
$input = doctor_input();
$error = save_doctor($account['id'], $input);

if ($error !== null) {
    unset($input['password'], $input['cpassword']);
    flash_set('doctor_form', ['values' => $input, 'error' => $error]);
    redirect('settings.php?action=edit');
}

redirect('settings.php?action=edited');
