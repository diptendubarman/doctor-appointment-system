<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
require_post_with_csrf();

delete_doctor($account['id']);
logout_user();

redirect('../login.php');
