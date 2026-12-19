<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();

delete_session(post_int('id'));

redirect('schedule.php');
