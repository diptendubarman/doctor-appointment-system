<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_role(ROLE_ADMIN);
require_post_with_csrf();

$id = post_int('id');
$scope = post_str('scope');
if ($scope === 'series') {
    deactivate_schedule_series($id);
    flash_set('schedule_notice', 'Recurring schedule deactivated. Existing appointments are still booked.');
    redirect('schedule-series.php');
}
if ($scope === 'session') {
    db_exec('UPDATE schedules SET is_active = 0 WHERE schedule_id = ?', 'i', [$id]);
    flash_set('schedule_notice', 'Session deactivated. Existing appointments are still booked.');
}
redirect('schedule.php');
