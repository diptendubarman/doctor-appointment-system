<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
refresh_recurring_schedules();
$doctor_id = $account['id'];

$filterDate = parse_date(get_str('schedule_date'));

$from = ' FROM schedules WHERE schedules.doctor_id = ?';
$types = 'i';
$params = [$doctor_id];
if ($filterDate !== null) {
    $from .= ' AND schedules.schedule_date = ?';
    $types .= 's';
    $params[] = $filterDate;
    $order = ' ORDER BY schedules.schedule_time, schedules.schedule_id';
} else {
    $order = ' ORDER BY schedules.schedule_date DESC, schedules.schedule_time DESC, schedules.schedule_id DESC';
}
$pager = paginate((int) db_value('SELECT COUNT(*)' . $from, $types, $params));
$sessions = db_all(
    'SELECT schedules.schedule_id, schedules.title, schedules.schedule_date, schedules.schedule_time, schedules.maximum_patients, schedules.is_active,
            (SELECT COUNT(*) FROM appointments WHERE appointments.schedule_id = schedules.schedule_id) AS booked'
        . $from . $order . sql_limit($pager),
    $types,
    $params
);
page_start('My Sessions');
layout_start(ROLE_DOCTOR, 'schedule.php', $account, 'My Sessions');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'date', 'name' => 'schedule_date', 'label' => 'Date', 'value' => $filterDate ?? '']], [['label' => 'My Appointments', 'href' => 'appointment.php', 'icon' => 'book-hover.svg']]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;width: 100%;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">My Sessions (<?php echo $pager['total']; ?>)</p>
            </td>
        </tr>
        <tr>
            <td colspan="4">
                <center>
                    <div class="abc scroll">
                        <table width="93%" class="sub-table scrolldown data-table" border="0">
                            <thead>
                                <tr>
                                    <th class="table-headin">Session Title</th>
                                    <th class="table-headin">Scheduled Date &amp; Time</th>
                                    <th class="table-headin">Booked / Maximum</th>
                                    <th class="table-headin">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$sessions): ?>
                                    <?php echo empty_row(4, "We couldn't find any sessions!", 'schedule.php', 'Show all Sessions'); ?>
                                    <?php else: foreach ($sessions as $row): $sid = (int) $row['schedule_id']; ?>
                                        <tr>
                                            <td>
                                                <?php echo hs($row['title'], 30); ?>
                                                <?php if (!$row['is_active']): ?><br><small>Inactive</small><?php endif; ?>
                                            </td>
                                            <td style="text-align:center;"><?php echo h(fmt_date($row['schedule_date']) . ' ' . fmt_time($row['schedule_time'])); ?></td>
                                            <td style="text-align:center;"><?php echo (int) $row['booked'] . ' / ' . (int) $row['maximum_patients']; ?></td>
                                            <td>
                                                <div style="display:flex;justify-content: center;">
                                                    <a href="?action=view&amp;id=<?php echo $sid; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-view" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">View</span></button></a>
                                                    &nbsp;&nbsp;&nbsp;
                                                    <a href="?action=drop&amp;id=<?php echo $sid; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-delete" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">Cancel Session</span></button></a>
                                                </div>
                                            </td>
                                        </tr>
                                <?php endforeach;
                                endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php echo pagination_bar($pager); ?>
                </center>
            </td>
        </tr>
    </table>
</main>
<?php
layout_end();

$action = get_str('action');
$id = get_int('id');

if ($action === 'drop') {
    $session = db_one('SELECT title FROM schedules WHERE schedule_id = ? AND doctor_id = ?', 'ii', [$id, $doctor_id]);
    if ($session !== null) {
        echo popup_confirm(
            'Are you sure?',
            'You want to cancel this session<br>(' . hs($session['title'], 40) . ').<br>All appointments in it will also be cancelled.',
            'delete-session.php',
            ['id' => $id],
            'schedule.php'
        );
    }
} elseif ($action === 'view') {
    echo session_details_popup($id, 'schedule.php', $doctor_id);
}

page_end();
