<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
$doctor_id = $account['id'];

$filterDate = parse_date(get_str('schedule_date'));

$from = ' FROM schedules
        INNER JOIN appointments ON schedules.schedule_id = appointments.schedule_id
        INNER JOIN patients ON patients.patient_id = appointments.patient_id
        LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
        WHERE schedules.doctor_id = ?';
$types = 'i';
$params = [$doctor_id];
if ($filterDate !== null) {
    $from .= ' AND schedules.schedule_date = ?';
    $types .= 's';
    $params[] = $filterDate;
    $order = ' ORDER BY schedules.schedule_time, schedules.schedule_id, (appointments.appointment_number IS NULL), appointments.appointment_number';
} else {
    $order = ' ORDER BY schedules.schedule_date DESC, schedules.schedule_time DESC, schedules.schedule_id DESC, (appointments.appointment_number IS NULL), appointments.appointment_number ASC';
}
$pager = paginate((int) db_value('SELECT COUNT(*)' . $from, $types, $params));
$appointments = db_all(
    'SELECT appointments.appointment_id, schedules.title, patients.patient_name, schedules.schedule_date, schedules.schedule_time,
            appointments.appointment_number, appointments.booking_date, appointments.consultation_status, appointments.consultation_completed_at,
            COALESCE(payments.payment_status, \'pending\') AS payment_status' . $from . $order . sql_limit($pager),
    $types,
    $params
);
page_start('My Appointments');
layout_start(ROLE_DOCTOR, 'appointment.php', $account, 'My Appointments');
?>
<main class="dash-body">
    <?php echo consultation_notice(); ?>
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'date', 'name' => 'schedule_date', 'label' => 'Session date', 'value' => $filterDate ?? '']], [['label' => 'My Sessions', 'href' => 'schedule.php', 'icon' => 'session-iceblue.svg']]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;width: 100%;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">My Appointments (<?php echo $pager['total']; ?>)</p>
            </td>
        </tr>
        <tr>
            <td colspan="4">
                <center>
                    <div class="abc scroll">
                        <table width="93%" class="sub-table scrolldown data-table" border="0">
                            <thead>
                                <tr>
                                    <th class="table-headin">Patient Name</th>
                                    <th class="table-headin">Token / Booking</th>
                                    <th class="table-headin">Session Title</th>
                                    <th class="table-headin">Session Date &amp; Time</th>
                                    <th class="table-headin">Booking Date</th>
                                    <th class="table-headin">Status</th>
                                    <th class="table-headin">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$appointments): ?>
                                    <?php echo empty_row(7, "We couldn't find any appointments!", 'appointment.php', 'Show all Appointments'); ?>
                                    <?php else: foreach ($appointments as $row): ?>
                                        <tr>
                                            <td style="font-weight:600;"> &nbsp;<?php echo hs($row['patient_name'], 25); ?></td>
                                            <td style="text-align:center;font-size:15px;font-weight:500; color: var(--btnnicetext);"><?php echo h(appointment_token_label($row['appointment_number'])); ?></td>
                                            <td><?php echo hs($row['title'], 15); ?></td>
                                            <td style="text-align:center;"><?php echo h(fmt_date($row['schedule_date']) . ' @' . fmt_time($row['schedule_time'])); ?></td>
                                            <td style="text-align:center;"><?php echo h(fmt_date($row['booking_date'])); ?></td>
                                            <td><?php echo consultation_status_badge($row['consultation_status']); ?></td>
                                            <td>
                                                <div class="consultation-row-actions">
                                                    <?php echo consultation_actions($row); ?>
                                                    <?php if ($row['consultation_status'] === 'scheduled' && $row['payment_status'] !== 'paid'): ?>
                                                    <a href="?action=drop&amp;id=<?php echo (int) $row['appointment_id']; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-delete" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">Cancel</span></button></a>
                                                    <?php elseif ($row['consultation_status'] === 'scheduled'): ?>
                                                    <small>Prepaid booking; contact the clinic about cancellation and refund.</small>
                                                    <?php endif; ?>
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

if (get_str('action') === 'drop') {
    $id = get_int('id');
    $appointment = db_one(
        'SELECT patients.patient_name, appointments.appointment_number, schedules.title FROM appointments
         INNER JOIN patients ON patients.patient_id = appointments.patient_id
         INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
         LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
         WHERE appointments.consultation_status = \'scheduled\' AND appointments.appointment_id = ? AND schedules.doctor_id = ? AND COALESCE(payments.payment_status, \'pending\') <> \'paid\'',
        'ii',
        [$id, $doctor_id]
    );
    if ($appointment !== null) {
        echo popup_confirm(
            'Are you sure?',
            'You want to cancel this appointment<br><br>
             Patient Name: &nbsp;<b>' . hs($appointment['patient_name'], 40) . '</b><br>
             Session: &nbsp;<b>' . hs($appointment['title'], 40) . '</b><br>
             Booking Type: &nbsp;<b>' . h(appointment_token_label($appointment['appointment_number'])) . '</b><br><br>',
            'delete-appointment.php',
            ['id' => $id],
            'appointment.php'
        );
    }
}

page_end();
