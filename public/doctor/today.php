<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
$role = ROLE_DOCTOR;
require APPPATH . 'Views/today.php';
