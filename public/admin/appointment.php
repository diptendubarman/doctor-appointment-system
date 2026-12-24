<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);

$filterDate = parse_date(get_str('schedule_date'));
$filterDoc = get_int('doctor_id');

$where = [];
$types = '';
$params = [];
if ($filterDate !== null) {
    $where[] = 'schedules.schedule_date = ?';
    $types .= 's';
    $params[] = $filterDate;
}
if ($filterDoc > 0) {
    $where[] = 'schedules.doctor_id = ?';
    $types .= 'i';
    $params[] = $filterDoc;
}

$from = ' FROM schedules INNER JOIN appointments ON schedules.schedule_id = appointments.schedule_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
// Ends on unique columns, so every row lands on exactly one page.
$order = ' ORDER BY schedules.schedule_date DESC, schedules.schedule_time DESC, schedules.schedule_id DESC, (appointments.appointment_number IS NULL), appointments.appointment_number ASC';

$totalAppointments = (int) db_value('SELECT COUNT(*) FROM appointments');
$pager = paginate($where ? (int) db_value('SELECT COUNT(*)' . $from, $types, $params) : $totalAppointments);

// Pick the page's appointments on the narrow schedule + appointment join first, then load
// names for just those rows: sorting the full four-table join is ~8x slower on large tables.
$ids = array_map('intval', array_column(db_all('SELECT appointments.appointment_id' . $from . $order . sql_limit($pager), $types, $params), 'appointment_id'));
$appointments = $ids ? db_all(
    'SELECT appointments.appointment_id, schedules.title, doctors.doctor_name, patients.patient_name, schedules.schedule_date, schedules.schedule_time,
            appointments.appointment_number, appointments.booking_date, appointments.consultation_status, appointments.consultation_completed_at,
            appointments.consultation_fee, COALESCE(payments.payment_status, \'pending\') AS payment_status, payments.payment_amount, payments.payment_collected_at
     FROM schedules
     INNER JOIN appointments ON schedules.schedule_id = appointments.schedule_id
     LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
     INNER JOIN patients ON patients.patient_id = appointments.patient_id
     INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id
     WHERE appointments.appointment_id IN (' . implode(',', $ids) . ')' . $order
) : [];
page_start('Appointments');
layout_start(ROLE_ADMIN, 'appointment.php', $account, 'Appointment Manager');
?>
<main class="dash-body">
    <?php echo consultation_notice(); ?>
    <?php echo pending_payment_notice(); ?>
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'date', 'name' => 'schedule_date', 'label' => 'Date', 'value' => $filterDate ?? ''], ['type' => 'select', 'name' => 'doctor_id', 'label' => 'Doctor', 'all' => 'All doctors', 'options' => doctor_options($filterDoc ?: null), 'value' => $filterDoc ?: '']], [['label' => 'Book Appointment', 'href' => '?action=add', 'primary' => true]]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;width: 100%;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">
                    <?php echo ($where ? 'Filtered Appointments (' . $pager['total'] . ')' : 'All Appointments (' . $totalAppointments . ')'); ?>
                </p>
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
                                    <th class="table-headin">Doctor</th>
                                    <th class="table-headin">Session Title</th>
                                    <th class="table-headin" style="font-size:10px">Session Date &amp; Time</th>
                                    <th class="table-headin">Booking Date</th>
                                    <th class="table-headin">Status</th>
                                    <th class="table-headin">Payment</th>
                                    <th class="table-headin">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$appointments): ?>
                                    <?php echo empty_row(9, "We couldn't find any appointments!", 'appointment.php', 'Show all Appointments'); ?>
                                    <?php else: foreach ($appointments as $row): ?>
                                        <tr>
                                            <td style="font-weight:600;"> &nbsp;<?php echo hs($row['patient_name'], 25); ?></td>
                                            <td style="text-align:center;font-size:15px;font-weight:500; color: var(--btnnicetext);"><?php echo h(appointment_token_label($row['appointment_number'])); ?></td>
                                            <td><?php echo hs($row['doctor_name'], 25); ?></td>
                                            <td><?php echo hs($row['title'], 15); ?></td>
                                            <td style="text-align:center;font-size:12px;"><?php echo h(fmt_date($row['schedule_date'])); ?><br><?php echo h(fmt_time($row['schedule_time'])); ?></td>
                                            <td style="text-align:center;"><?php echo h(fmt_date($row['booking_date'])); ?></td>
                                            <td><?php echo consultation_status_badge($row['consultation_status']); ?></td>
                                            <td><?php echo payment_status_badge($row); ?></td>
                                            <td>
                                                <div class="consultation-row-actions">
                                                    <?php echo consultation_actions($row); ?>
                                                    <?php echo advance_payment_link($row); ?>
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

$action = get_str('action');

if ($action === 'add') {
    $form = flash_get('appointment_form', ['values' => [], 'error' => null]);
    $v = $form['values'];
    $isNew = ($v['patient_mode'] ?? 'existing') === 'new';
    $sessionOptions = open_session_options(isset($v['schedule_id']) ? (int) $v['schedule_id'] : null);

    if ($sessionOptions === '') {
        echo popup_message('No sessions available', 'There are no upcoming sessions with free slots.<br>Add a session in the Schedule section first.', 'appointment.php');
    } else {
        echo popup_form_open('appointment.php', 'Add New Appointment', 'add-appointment.php', $form['error']) . '
                <div class="form-grid">
                    ' . form_row('Session', '<select id="schedule_id" name="schedule_id" class="box" required><option value="" disabled' . (empty($v['schedule_id']) ? ' selected' : '') . ' hidden>Choose an upcoming session</option>' . $sessionOptions . '</select>', 'schedule_id') . '
                    <div class="field">
                        <span class="field-label">Patient</span>
                        <div class="segmented" role="radiogroup" aria-label="Patient">
                            <label><input type="radio" name="patient_mode" value="existing"' . ($isNew ? '' : ' checked') . '><span>Existing patient</span></label>
                            <label><input type="radio" name="patient_mode" value="new"' . ($isNew ? ' checked' : '') . '><span>New patient</span></label>
                        </div>
                    </div>
                </div>
                <fieldset id="existing-patient" class="form-grid form-section"' . ($isNew ? ' disabled hidden' : '') . '>
                    ' . form_row('Select Patient', patient_picker(isset($v['patient_id']) ? (int) $v['patient_id'] : null), 'patient_id-search') . '
                </fieldset>
                <fieldset id="new-patient" class="form-grid form-section"' . ($isNew ? '' : ' disabled hidden') . '>
                    <legend>New patient details</legend>
                    ' . form_row('Full Name', '<input type="text" id="name" name="name" class="input-text" placeholder="Patient\'s full name" value="' . h($v['name'] ?? '') . '" maxlength="255" required>', 'name') . '
                    ' . form_row('Email', '<input type="email" id="email" name="email" class="input-text" placeholder="Used to log in" value="' . h($v['email'] ?? '') . '" maxlength="255" required>', 'email', true) . '
                    ' . form_row('Mobile Number', '<input type="tel" id="tele" name="tele" class="input-text" placeholder="e.g. +91 98765 43210" value="' . h($v['tele'] ?? '') . '" pattern="' . h(MOBILE_PATTERN) . '" title="' . h(MOBILE_HINT) . '" required>', 'tele', true) . '
                    ' . form_row('Date of Birth', '<input type="date" id="dob" name="dob" class="input-text" max="' . h(today()) . '" value="' . h($v['dob'] ?? '') . '" required>', 'dob', true) . '
                    ' . form_row('Aadhaar Number (optional)', '<input type="text" id="aadhaar" name="aadhaar" class="input-text" placeholder="12-digit Aadhaar Number" value="' . h($v['aadhaar'] ?? '') . '" inputmode="numeric" pattern="' . h(AADHAAR_PATTERN) . '" title="12-digit Aadhaar number">', 'aadhaar', true) . '
                    ' . form_row('Address', '<input type="text" id="address" name="address" class="input-text" placeholder="House No., Street, City, State, PIN Code" value="' . h($v['address'] ?? '') . '" maxlength="255" required>', 'address') . '
                    ' . form_row('Password (optional)', '<input type="password" id="password" name="password" class="input-text" placeholder="Optional" minlength="' . PASSWORD_MIN_LENGTH . '" autocomplete="new-password">', 'password', false, 'Leave blank to generate a temporary password, shown once after booking.') . '
                </fieldset>' . popup_form_close('appointment.php', 'Book Appointment') . '
    <script>' . patient_picker_script() . '
        // Show only the fields for the chosen patient type. Disabled fields are not
        // validated or submitted, so the hidden section never blocks the form.
        document.querySelectorAll(\'input[name="patient_mode"]\').forEach(function (radio) {
            radio.addEventListener("change", function () {
                var isNew = this.value === "new";
                var existing = document.getElementById("existing-patient");
                var fresh = document.getElementById("new-patient");
                existing.disabled = existing.hidden = isNew;
                fresh.disabled = fresh.hidden = !isNew;
            });
        });
    </script>';
    }
} elseif ($action === 'added') {
    $info = flash_get('appointment_added');
    if ($info !== null) {
        $body = 'Patient: <b>' . h($info['patient_name']) . '</b><br>
                 Session: <b>' . h($info['title']) . '</b> with ' . h($info['doctor_name']) . '<br>
                 ' . h(fmt_date($info['schedule_date']) . ' at ' . fmt_time($info['schedule_time'])) . '<br><br>
                 Booking Type: <b>' . h(appointment_token_label($info['appointment_number'])) . '</b><br>
                 Consultation Fee: <b>' . h(fmt_fee($info['fee'])) . '</b><br>
                 ' . ((float) $info['fee'] > 0 ? 'A token will be issued after the clinic confirms full advance payment.' : 'This free consultation remains a general appointment.');
        if ($info['new_patient']) {
            $body .= '<br><br>A patient account was created. Login email: <b>' . h($info['patient_email']) . '</b>';
            if ($info['generated_password'] !== null) {
                $body .= '<br>Temporary password: <b style="font-family:monospace;font-size:16px">' . h($info['generated_password']) . '</b>
                          <br><small>Give this to the patient now. It will not be shown again; they can change it in Settings.</small>';
            }
        }
        echo popup_message('Appointment booked successfully!', $body, 'appointment.php');
    }
} elseif ($action === 'drop') {
    $id = get_int('id');
    $appointment = db_one(
        'SELECT patients.patient_name, appointments.appointment_number, schedules.title FROM appointments
         INNER JOIN patients ON patients.patient_id = appointments.patient_id
         INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
         LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
         WHERE appointments.consultation_status = \'scheduled\' AND appointments.appointment_id = ? AND COALESCE(payments.payment_status, \'pending\') <> \'paid\'',
        'i',
        [$id]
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

echo admin_payment_prompt('appointment.php');
echo admin_advance_payment_prompt('appointment.php');
page_end();
