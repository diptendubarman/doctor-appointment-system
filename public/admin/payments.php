<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);
$status = get_str('status') === 'paid' ? 'paid' : 'pending';
$from = " FROM payments INNER JOIN appointments ON appointments.appointment_id = payments.appointment_id
    INNER JOIN patients ON patients.patient_id = appointments.patient_id
    INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
    INNER JOIN doctors ON doctors.doctor_id = payments.doctor_id
    WHERE appointments.consultation_status = 'completed' AND payments.payment_amount > 0 AND payments.payment_status = ?";
$pager = paginate((int) db_value('SELECT COUNT(*)' . $from, 's', [$status]), 20);
$rows = db_all('SELECT appointments.*, payments.payment_id, payments.payment_amount, payments.payment_status, payments.payment_collected_at, patients.patient_name, schedules.title, doctors.doctor_name' . $from
    . ' ORDER BY appointments.consultation_completed_at DESC, appointments.appointment_id DESC' . sql_limit($pager), 's', [$status]);
page_start('Payments');
layout_start(ROLE_ADMIN, 'payments.php', $account, 'Consultation Payments');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing:0;margin:0;padding:0;">
        <?php echo toolbar_row([
            ['type' => 'select', 'name' => 'status', 'label' => 'Payment status', 'all' => 'Pending payments',
             'value' => $status === 'paid' ? 'paid' : '', 'options' => '<option value="paid"' . ($status === 'paid' ? ' selected' : '') . '>Paid payments</option>'],
        ], [['label' => "Today's Overview", 'href' => 'today.php', 'icon' => 'session-iceblue.svg'], ['label' => 'Refresh', 'href' => 'payments.php?status=' . $status]]); ?>
        <tr><td colspan="4">
            <?php echo consultation_notice(); ?>
            <h2 class="heading-main12 consultation-section-title"><?php echo $status === 'paid' ? 'Collected Payments' : 'Payments to Collect'; ?> (<?php echo $pager['total']; ?>)</h2>
            <p class="consultation-page-description">Completed consultations across all dates. Amounts use the fee recorded when booking.</p>
        </td></tr>
        <tr><td colspan="4">
            <center>
                <div class="abc scroll">
                    <table width="93%" class="sub-table scrolldown data-table" border="0">
                        <thead><tr>
                            <th class="table-headin" scope="col">Patient Name</th>
                            <th class="table-headin" scope="col">Doctor / Session</th>
                            <th class="table-headin" scope="col">Amount</th>
                            <th class="table-headin" scope="col">Consultation Completed</th>
                            <th class="table-headin" scope="col">Payment Status</th>
                            <th class="table-headin" scope="col"><?php echo $status === 'paid' ? 'Collected At' : 'Actions'; ?></th>
                        </tr></thead>
                        <tbody>
                        <?php if (!$rows): ?>
                            <?php echo empty_row(6, $status === 'paid' ? 'No payments collected yet.' : 'No payments awaiting collection.', 'appointment.php', 'View Appointments'); ?>
                        <?php else: foreach ($rows as $row): ?>
                            <tr>
                                <td style="font-weight:600"><?php echo hs($row['patient_name'], 25); ?></td>
                                <td><?php echo hs($row['doctor_name'], 25); ?><br><small><?php echo hs($row['title'], 30); ?></small></td>
                                <td style="font-weight:600"><?php echo h(fmt_fee($row['payment_amount'])); ?></td>
                                <td><?php echo h(fmt_date($row['consultation_completed_at'])); ?><br><small><?php echo h(fmt_time(substr($row['consultation_completed_at'], 11))); ?></small></td>
                                <td><?php echo payment_status_badge($row); ?></td>
                                <td<?php echo $status === 'pending' ? ' class="cell-actions"' : ''; ?>>
                                    <?php if ($status === 'pending'): ?><div class="consultation-row-actions"><?php echo payment_collection_link($row); ?></div>
                                    <?php else: ?><?php echo h(fmt_date($row['payment_collected_at'])); ?><br><small><?php echo h(fmt_time(substr($row['payment_collected_at'], 11))); ?></small><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php echo pagination_bar($pager); ?>
            </center>
        </td></tr>
    </table>
</main>
<?php
layout_end();
echo admin_payment_prompt('payments.php');
page_end();
