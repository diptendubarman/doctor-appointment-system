<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
require_post_with_csrf();

// Patients can only edit their own account.
$input = patient_input();
$error = save_patient($account['id'], $input);

if ($error !== null) {
    unset($input['password'], $input['cpassword']);
    flash_set('patient_form', ['values' => $input, 'error' => $error]);
    redirect('settings.php?action=edit');
}

redirect('settings.php?action=edited');
