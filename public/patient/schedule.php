<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
refresh_recurring_schedules();

$today = today();
$keyword = get_str('search');
$filterDate = parse_date(get_str('schedule_date'));

$from = ' FROM schedules
        INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id
        LEFT JOIN specialties ON specialties.specialty_id = doctors.specialty_id
        WHERE schedules.is_active = 1 AND schedules.schedule_date >= ?';

$types = 's';
$params = [$today];
if ($keyword !== '') {
    $like = '%' . like_escape($keyword) . '%';
    // A date can be typed as DD-MM-YYYY, DD/MM/YYYY or YYYY-MM-DD.
    $from .= ' AND (doctors.doctor_email = ? OR doctors.doctor_name LIKE ? OR schedules.title LIKE ? OR specialties.specialty_name LIKE ? OR schedules.schedule_date = ?)';
    $types .= 'sssss';
    array_push($params, $keyword, $like, $like, $like, parse_date($keyword) ?? '');
}
if ($filterDate !== null) {
    $from .= ' AND schedules.schedule_date = ?';
    $types .= 's';
    $params[] = $filterDate;
}
// Three cards per row, so a page holds whole rows.
$pager = paginate((int) db_value('SELECT COUNT(*)' . $from, $types, $params), 24);
$sessions = db_all(
    'SELECT schedules.schedule_id, schedules.title, schedules.schedule_date, schedules.schedule_time, schedules.maximum_patients,
            doctors.doctor_name, doctors.consultation_fee, specialties.specialty_name,
            (SELECT COUNT(*) FROM appointments WHERE appointments.schedule_id = schedules.schedule_id) AS booked'
        . $from . ' ORDER BY schedules.schedule_date ASC, schedules.schedule_time ASC, schedules.schedule_id' . sql_limit($pager),
    $types,
    $params
);
page_start('Scheduled Sessions');
layout_start(ROLE_PATIENT, 'schedule.php', $account, 'Scheduled Sessions');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'search', 'name' => 'search', 'label' => 'Search', 'placeholder' => 'Doctor, specialty or session', 'value' => $keyword], ['type' => 'date', 'name' => 'schedule_date', 'label' => 'Date', 'value' => $filterDate ?? '']], [['label' => 'My Bookings', 'href' => 'appointment.php', 'icon' => 'book-hover.svg']]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;width: 100%;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">
                    <?php echo ($keyword !== '' || $filterDate !== null ? 'Filtered' : 'Upcoming') . ' Sessions (' . $pager['total'] . ')'; ?>
                </p>
            </td>
        </tr>
        <tr>
            <td colspan="4">
                <center>
                    <div class="abc scroll">
                        <table width="100%" class="sub-table scrolldown card-grid" border="0" style="padding: 50px;border:none">
                            <tbody>
                                <?php if (!$sessions): ?>
                                    <?php echo empty_row(3, "We couldn't find any upcoming sessions!", 'schedule.php', 'Show all Sessions'); ?>
                                    <?php else: foreach (array_chunk($sessions, 3) as $chunk): ?>
                                        <tr>
                                            <?php foreach ($chunk as $row): $full = (int) $row['booked'] >= (int) $row['maximum_patients']; ?>
                                                <td style="width: 25%;">
                                                    <div class="dashboard-items search-items">
                                                        <div style="width:100%">
                                                            <div class="h1-search"><?php echo hs($row['title'], 21); ?></div><br>
                                                            <div class="h3-search"><?php echo hs($row['doctor_name'], 30); ?></div>
                                                            <div class="h4-search"><?php echo hs($row['specialty_name'] ?? '', 34); ?></div>
                                                            <div class="h4-search">
                                                                <?php echo h(fmt_date($row['schedule_date'])); ?><br>Starts: <b>@<?php echo h(fmt_time($row['schedule_time'])); ?></b><br>
                                                                Fee: <b><?php echo h(fmt_fee($row['consultation_fee'])); ?></b><br>
                                                                <?php echo $full ? 'Fully booked' : ((int) $row['maximum_patients'] - (int) $row['booked']) . ' of ' . (int) $row['maximum_patients'] . ' slots available'; ?>
                                                            </div>
                                                            <br>
                                                            <?php if ($full): ?>
                                                                <button class="login-btn btn-primary-soft btn" style="padding-top:11px;padding-bottom:11px;width:100%;opacity:.5;cursor:not-allowed" disabled><span class="tn-in-text">Fully Booked</span></button>
                                                            <?php else: ?>
                                                                <a href="booking.php?id=<?php echo (int) $row['schedule_id']; ?>"><button class="login-btn btn-primary-soft btn" style="padding-top:11px;padding-bottom:11px;width:100%"><span class="tn-in-text">Book Now</span></button></a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </td>
                                            <?php endforeach; ?>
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
page_end();
