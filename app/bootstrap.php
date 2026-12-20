<?php

/**
 * Loads the application. Every entry script in public/ requires this first,
 * before any output:
 *
 *   require_once __DIR__ . '/../app/bootstrap.php';      // public/login.php
 *   require_once __DIR__ . '/../../app/bootstrap.php';   // public/admin/index.php
 */

require_once __DIR__ . '/Config/config.php';
require_once APPPATH . 'Database/connection.php';
require_once APPPATH . 'Helpers/app_helper.php';
require_once APPPATH . 'Helpers/schedule_helper.php';
require_once APPPATH . 'Helpers/layout_helper.php';
require_once APPPATH . 'Helpers/accounts_helper.php';
require_once APPPATH . 'Helpers/search_helper.php';
require_once APPPATH . 'Helpers/consultation_helper.php';
require_once APPPATH . 'Helpers/payment_helper.php';
