<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();

$doctor_id = get_int('id');
$input = doctor_input();
$error = save_doctor($doctor_id, $input);

if ($error !== null) {
    unset($input['password'], $input['cpassword']);
    flash_set('doctor_form', ['values' => $input, 'error' => $error]);
    redirect('doctors.php?action=edit&id=' . $doctor_id);
}

redirect('doctors.php?action=edited');
