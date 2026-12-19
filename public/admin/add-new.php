<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();

$input = doctor_input();
$error = save_doctor(null, $input);

if ($error !== null) {
    unset($input['password'], $input['cpassword']);
    flash_set('doctor_form', ['values' => $input, 'error' => $error]);
    redirect('doctors.php?action=add');
}

redirect('doctors.php?action=added');
