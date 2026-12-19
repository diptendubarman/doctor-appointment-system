<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);
$role = ROLE_ADMIN;
require APPPATH . 'Views/today.php';
