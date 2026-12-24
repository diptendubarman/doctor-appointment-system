<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
$patient_id = $account['id'];

$today = today();
$filterDate = parse_date(get_str('schedule_date'));

$from = ' FROM schedules
        INNER JOIN appointments ON schedules.schedule_id = appointments.schedule_id
        LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
        INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id
        WHERE appointments.patient_id = ?';
$types = 'i';
$params = [$patient_id];
if ($filterDate !== null) {
    $from .= ' AND schedules.schedule_date = ?';
    $types .= 's';
    $params[] = $filterDate;
}
// Three cards per row, so a page holds whole rows.
$pager = paginate((int) db_value('SELECT COUNT(*)' . $from, $types, $params), 24);

$select = 'SELECT appointments.appointment_id, schedules.title, doctors.doctor_name, schedules.schedule_date, schedules.schedule_time,
                  appointments.appointment_number, appointments.booking_date, appointments.consultation_fee, appointments.consultation_status, COALESCE(payments.payment_status, \'pending\') AS payment_status' . $from;
if ($filterDate !== null) {
    $bookings = db_all($select . ' ORDER BY schedules.schedule_time, schedules.schedule_id' . sql_limit($pager), $types, $params);
} else {
    // Upcoming bookings first (soonest first), then past ones (most recent first).
    $bookings = db_all(
        $select . ' ORDER BY schedules.schedule_date < ? ASC,
                 CASE WHEN schedules.schedule_date >= ? THEN schedules.schedule_date END ASC,
                 schedules.schedule_date DESC, schedules.schedule_time ASC, schedules.schedule_id' . sql_limit($pager),
        $types . 'ss',
        [...$params, $today, $today]
    );
}
page_start('My Bookings');
layout_start(ROLE_PATIENT, 'appointment.php', $account, 'My Bookings');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'date', 'name' => 'schedule_date', 'label' => 'Session date', 'value' => $filterDate ?? '']], [['label' => 'Book a Session', 'href' => 'schedule.php', 'primary' => true]]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;width: 100%;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">My Bookings (<?php echo $pager['total']; ?>)</p>
            </td>
        </tr>
        <tr>
            <td colspan="4">
                <center>
                    <div class="abc scroll">
                        <table width="93%" class="sub-table scrolldown card-grid" border="0" style="border:none">
                            <tbody>
                                <?php if (!$bookings): ?>
                                    <?php echo empty_row(3, "You don't have any bookings yet.", 'schedule.php', 'Book a Doctor'); ?>
                                    <?php else: foreach (array_chunk($bookings, 3) as $chunk): ?>
                                        <tr>
                                            <?php foreach ($chunk as $row): $upcoming = $row['schedule_date'] >= $today && $row['consultation_status'] === 'scheduled'; ?>
                                                <td style="width: 25%;">
                                                    <div class="dashboard-items search-items">
                                                        <div style="width:100%;">
                                                            <div class="h3-search">
                                                                <?php echo consultation_status_badge($row['consultation_status']); ?><br>
                                                                <?php echo payment_status_badge($row); ?><br>
                                                                Booking Date: <?php echo h(fmt_date($row['booking_date'])); ?><br>
                                                                Reference Number: EDOC-<?php echo str_pad((string) (int) $row['appointment_id'], 6, '0', STR_PAD_LEFT); ?>
                                                            </div>
                                                            <div class="h1-search"><?php echo hs($row['title'], 21); ?><br></div>
                                                            <div class="h3-search">
                                                                <?php echo $row['appointment_number'] === null ? 'Appointment Type:' : 'Token Number:'; ?><div class="h1-search"><?php echo h(appointment_token_label($row['appointment_number'])); ?></div>
                                                            </div>
                                                            <div class="h3-search"><?php echo hs($row['doctor_name'], 30); ?></div>
                                                            <div class="h4-search">
                                                                Scheduled Date: <?php echo h(fmt_date($row['schedule_date'])); ?><br>Starts: <b>@<?php echo h(fmt_time($row['schedule_time'])); ?></b><br>
                                                                Consultation Fee: <b><?php echo h(fmt_fee($row['consultation_fee'])); ?></b>
                                                            </div>
                                                            <br>
                                                            <?php if ($upcoming && $row['payment_status'] !== 'paid'): ?>
                                                                <a href="?action=drop&amp;id=<?php echo (int) $row['appointment_id']; ?>"><button class="login-btn btn-primary-soft btn" style="padding-top:11px;padding-bottom:11px;width:100%"><span class="tn-in-text">Cancel Booking</span></button></a>
                                                            <?php elseif ($upcoming): ?>
                                                                <span class="consultation-completed-time">Prepaid bookings cannot be canceled online; contact the clinic about cancellation and refund.</span>
                                                            <?php else: ?>
                                                                <span class="consultation-completed-time"><?php echo $row['consultation_status'] === 'completed' ? 'Consultation completed' : 'Session date passed'; ?></span>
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

$action = get_str('action');

if ($action === 'booking-added') {
    $fee = flash_get('booked_fee');
    echo popup_message(
        'Booking successful.',
        'Your booking is a <b>general appointment</b>.'
            . ($fee === null ? '' : ((float) $fee > 0
                ? '<br>A token is issued after the clinic confirms advance payment of <b>' . h(fmt_inr((float) $fee)) . '</b>.'
                : '<br>This consultation is free, so it remains a general appointment.')),
        'appointment.php'
    );
} elseif ($action === 'drop') {
    $id = get_int('id');
    $booking = db_one(
        'SELECT schedules.title, doctors.doctor_name FROM appointments
         INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
         INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
         LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
         WHERE appointments.appointment_id = ? AND appointments.patient_id = ? AND appointments.consultation_status = \'scheduled\'
           AND COALESCE(payments.payment_status, \'pending\') <> \'paid\'',
        'ii',
        [$id, $patient_id]
    );
    if ($booking !== null) {
        echo popup_confirm(
            'Are you sure?',
            'You want to cancel this appointment?<br><br>
             Session Name: &nbsp;<b>' . hs($booking['title'], 40) . '</b><br>
             Doctor Name: &nbsp;<b>' . hs($booking['doctor_name'], 40) . '</b><br><br>',
            'delete-appointment.php',
            ['id' => $id],
            'appointment.php'
        );
    }
}

page_end();
