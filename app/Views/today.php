<?php
/** Shared monitoring screen. $role and $account come from the authenticated entry page. */
$data = today_consultation_data($role, $account);
$summary = $data['summary'];
$filters = [];
if ($role === ROLE_ADMIN) {
    $filters[] = ['type' => 'select', 'name' => 'doctor_id', 'label' => 'Doctor', 'all' => 'All doctors', 'options' => doctor_options($data['doctorId']), 'value' => $data['doctorId'] ?? ''];
}
$filters[] = ['type' => 'select', 'name' => 'status', 'label' => 'Appointment status', 'all' => 'All statuses',
    'options' => '<option value="scheduled"' . ($data['status'] === 'scheduled' ? ' selected' : '') . '>Scheduled</option><option value="completed"' . ($data['status'] === 'completed' ? ' selected' : '') . '>Completed</option>',
    'value' => $data['status']];
if ($data['scheduleId'] > 0) {
    $filters[] = ['type' => 'select', 'name' => 'schedule_id', 'label' => 'Session', 'all' => 'All sessions',
        'options' => '<option value="' . $data['scheduleId'] . '" selected>Selected session #' . $data['scheduleId'] . '</option>', 'value' => $data['scheduleId']];
}
page_start("Today's Overview");
layout_start($role, 'today.php', $account, "Today's Overview");
?>
<main class="dash-body dashboard-page">
    <table border="0" width="100%" style="border-spacing:0;margin:0;padding:0;">
        <?php echo toolbar_row($filters, [['label' => 'Refresh', 'href' => 'today.php' . ($_GET ? '?' . http_build_query(array_intersect_key($_GET, array_flip(['doctor_id', 'schedule_id', 'status', 'page', 'sessions_page']))) : '')], ['label' => 'All Appointments', 'href' => 'appointment.php']]); ?>
        <tr><td colspan="4">
            <?php echo consultation_notice(); ?>
            <?php if ($role === ROLE_ADMIN) echo pending_payment_notice(); ?>
            <h2 class="heading-main12 consultation-section-title">Today's Overview</h2>
            <p class="consultation-page-description"><time datetime="<?php echo h(today()); ?>"><?php echo h(fmt_date(today())); ?></time> · Track today's sessions and complete consultations. All times are in IST.</p>
            <center>
                <table class="filter-container stats-grid" style="border:none" border="0">
                    <tr>
                        <?php foreach (['sessions' => ['Sessions', 'session-iceblue.svg'], 'appointments' => ['Appointments', 'book-hover.svg'], 'scheduled' => ['Scheduled', 'schedule-hover.svg'], 'completed' => ['Completed', 'view-iceblue.svg']] as $key => [$label, $icon]): ?>
                            <td style="width:25%">
                                <div class="dashboard-items" style="display:flex">
                                    <div><div class="h1-dashboard"><?php echo (int) $summary[$key]; ?></div><div class="h3-dashboard"><?php echo h($label); ?></div></div>
                                    <div class="btn-icon-back dashboard-icons" style="background-image:url('../img/icons/<?php echo h($icon); ?>')"></div>
                                </div>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                </table>
            </center>
        </td></tr>
        <tr><td colspan="4">
            <h2 id="today-sessions-title" class="heading-main12 consultation-section-title">Today's Sessions (<?php echo (int) $data['sessionCount']; ?>)</h2>
            <center>
                <div class="abc scroll">
                    <table width="93%" class="sub-table scrolldown data-table" border="0">
                        <thead><tr>
                            <th class="table-headin" scope="col">Session Title</th>
                            <th class="table-headin" scope="col">Doctor</th>
                            <th class="table-headin" scope="col">Time</th>
                            <th class="table-headin" scope="col">Booked / Maximum</th>
                            <th class="table-headin" scope="col">Scheduled</th>
                            <th class="table-headin" scope="col">Completed</th>
                            <th class="table-headin" scope="col">Actions</th>
                        </tr></thead>
                        <tbody>
                        <?php if (!$data['sessions']): ?>
                            <?php echo empty_row(7, 'No sessions scheduled for today.', 'schedule.php', 'Show all Sessions'); ?>
                        <?php else: foreach ($data['sessions'] as $session):
                            $booked = (int) $session['booked'];
                            $completed = (int) $session['completed'];
                            $query = ['schedule_id' => (int) $session['schedule_id']];
                            if ($role === ROLE_ADMIN && $data['doctorId'] !== null) $query['doctor_id'] = $data['doctorId'];
                        ?>
                            <tr>
                                <td style="font-weight:600">
                                    <?php echo hs($session['title'], 30); ?>
                                    <?php if (!$session['is_active']): ?><br><small>Inactive</small><?php endif; ?>
                                </td>
                                <td><?php echo hs($session['doctor_name'], 25); ?></td>
                                <td><?php echo h(fmt_time($session['schedule_time'])); ?></td>
                                <td><?php echo $booked; ?> / <?php echo (int) $session['maximum_patients']; ?></td>
                                <td><?php echo $booked - $completed; ?></td>
                                <td><?php echo $completed; ?></td>
                                <td class="cell-actions"><div class="consultation-row-actions"><a class="btn btn-primary-soft button-icon btn-view" href="today.php?<?php echo h(http_build_query($query)); ?>#today-appointments-title">View patient queue</a></div></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($data['sessionCount'] > 10): ?>
                    <nav class="pager" aria-label="Session pages">
                        <p class="pager-info">Session page <?php echo $data['sessionsPage']; ?> of <?php echo (int) ceil($data['sessionCount'] / 10); ?></p>
                        <div class="pager-links">
                        <?php foreach ([-1 => 'Previous sessions', 1 => 'Next sessions'] as $offset => $label):
                            $page = $data['sessionsPage'] + $offset;
                            if ($page < 1 || $page > (int) ceil($data['sessionCount'] / 10)) continue;
                            $query = ['sessions_page' => $page];
                            if ($role === ROLE_ADMIN && $data['doctorId'] !== null) $query['doctor_id'] = $data['doctorId'];
                        ?><a class="btn btn-primary-soft pager-btn" href="today.php?<?php echo h(http_build_query($query)); ?>"><?php echo h($label); ?></a><?php endforeach; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            </center>
        </td></tr>
        <tr><td colspan="4">
            <h2 id="today-appointments-title" class="heading-main12 consultation-section-title">Today's Appointments (<?php echo $data['pager']['total']; ?>)</h2>
            <?php if ($data['scheduleId'] > 0): ?><p class="consultation-page-description">Patient queue for the selected session.</p><?php endif; ?>
            <center>
                <div class="abc scroll">
                    <table width="93%" class="sub-table scrolldown data-table" border="0">
                        <thead><tr>
                            <th class="table-headin" scope="col">Patient Name</th>
                            <th class="table-headin" scope="col">Token / Booking</th>
                            <th class="table-headin" scope="col">Doctor / Session</th>
                            <th class="table-headin" scope="col">Time</th>
                            <th class="table-headin" scope="col">Status</th>
                            <th class="table-headin" scope="col">Payment</th>
                            <th class="table-headin" scope="col">Actions</th>
                        </tr></thead>
                        <tbody>
                        <?php if (!$data['appointments']): ?>
                            <?php echo empty_row(7, "No appointments match today's filters.", 'today.php', 'Show all today'); ?>
                        <?php else: foreach ($data['appointments'] as $row): ?>
                            <tr>
                                <td style="font-weight:600"><?php echo hs($row['patient_name'], 25); ?></td>
                                <td style="text-align:center;font-size:15px;font-weight:500;color:var(--btnnicetext)"><?php echo h(appointment_token_label($row['appointment_number'])); ?></td>
                                <td><?php echo hs($row['doctor_name'], 25); ?><br><small><?php echo hs($row['title'], 30); ?></small></td>
                                <td><?php echo h(fmt_time($row['schedule_time'])); ?></td>
                                <td><?php echo consultation_status_badge($row['consultation_status']); ?></td>
                                <td><?php echo payment_status_badge($row); ?></td>
                                <td class="cell-actions"><div class="consultation-row-actions"><?php echo consultation_actions($row, 'today'); ?></div></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php echo pagination_bar($data['pager']); ?>
            </center>
        </td></tr>
    </table>
</main>
<?php
layout_end();
if ($role === ROLE_ADMIN) echo admin_payment_prompt('today.php', true);
page_end();
?>
