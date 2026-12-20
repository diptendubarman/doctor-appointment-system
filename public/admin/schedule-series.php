<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);

$notice = flash_get('schedule_notice');
$pager = paginate((int) db_value('SELECT COUNT(*) FROM schedule_series'));
$series = db_all('SELECT schedule_series.*, doctors.doctor_name
                  FROM schedule_series INNER JOIN doctors ON doctors.doctor_id = schedule_series.doctor_id
                  ORDER BY schedule_series.is_active DESC, series_id DESC' . sql_limit($pager));

page_start('Recurring Schedules');
layout_start(ROLE_ADMIN, 'schedule.php', $account, 'Recurring Schedules');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing:0;">
        <?php echo toolbar_row([], [['label' => 'All Sessions', 'href' => 'schedule.php', 'icon' => 'back-iceblue.svg'], ['label' => 'Add Session', 'href' => 'schedule.php?action=add-session', 'primary' => true]]); ?>
        <?php if ($notice): ?>
            <tr><td colspan="4"><p role="status" style="margin-left:45px;"><?php echo h($notice); ?></p></td></tr>
        <?php endif; ?>
        <tr>
            <td colspan="4">
                <center>
                    <div class="abc scroll">
                        <table width="93%" class="sub-table scrolldown data-table" border="0">
                            <thead>
                                <tr>
                                    <th class="table-headin">Session Title</th>
                                    <th class="table-headin">Doctor</th>
                                    <th class="table-headin">Repeats</th>
                                    <th class="table-headin">Start Date</th>
                                    <th class="table-headin">Status</th>
                                    <th class="table-headin">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$series): ?>
                                    <?php echo empty_row(6, 'No recurring schedules yet.', 'schedule.php?action=add-session', 'Add Session'); ?>
                                <?php else: foreach ($series as $row): ?>
                                    <tr>
                                        <td><?php echo h($row['title']); ?></td>
                                        <td><?php echo h($row['doctor_name']); ?></td>
                                        <td><?php echo h(recurring_schedule_label($row['frequency'], (int) $row['weekdays'])); ?><br><?php echo h(fmt_time($row['schedule_time'])); ?></td>
                                        <td><?php echo h(fmt_date($row['start_date'])); ?></td>
                                        <td><?php echo $row['is_active'] ? 'Active' : 'Inactive'; ?></td>
                                        <td><?php if ($row['is_active']): ?>
                                            <a href="?action=deactivate&amp;id=<?php echo (int) $row['series_id']; ?>" class="btn-primary-soft btn">Deactivate</a>
                                        <?php endif; ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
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

if (get_str('action') === 'deactivate') {
    $id = get_int('id');
    $selected = db_one('SELECT title FROM schedule_series WHERE series_id = ? AND is_active = 1', 'i', [$id]);
    if ($selected !== null) {
        echo popup_confirm(
            'Deactivate Recurring Schedule',
            hs($selected['title'], 40) . ' will stop repeating. Sessions from today onward will close to new bookings. Existing appointments will stay booked.',
            'deactivate-schedule.php',
            ['id' => $id, 'scope' => 'series'],
            'schedule-series.php',
            'Deactivate'
        );
    }
}

page_end();
