<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
require_post_with_csrf();

// Patients can only delete their own account.
delete_patient($account['id']);
logout_user();

redirect('../login.php');
