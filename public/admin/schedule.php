<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);
refresh_recurring_schedules();
$notice = flash_get('schedule_notice');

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
    $where[] = 'doctors.doctor_id = ?';
    $types .= 'i';
    $params[] = $filterDoc;
}

$from = ' FROM schedules INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '');

$totalSessions = (int) db_value('SELECT COUNT(*) FROM schedules');
$pager = paginate($where ? (int) db_value('SELECT COUNT(*)' . $from, $types, $params) : $totalSessions);
$sessions = db_all(
    'SELECT schedules.schedule_id, schedules.title, doctors.doctor_name, schedules.schedule_date, schedules.schedule_time, schedules.maximum_patients, schedules.is_active, schedules.series_id,
            (SELECT COUNT(*) FROM appointments WHERE appointments.schedule_id = schedules.schedule_id) AS booked'
        . $from
        . ' ORDER BY schedules.schedule_date DESC, schedules.schedule_time DESC, schedules.schedule_id DESC'
        . sql_limit($pager),
    $types,
    $params
);
page_start('Schedule');
layout_start(ROLE_ADMIN, 'schedule.php', $account, 'Schedule Manager');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'date', 'name' => 'schedule_date', 'label' => 'Date', 'value' => $filterDate ?? ''], ['type' => 'select', 'name' => 'doctor_id', 'label' => 'Doctor', 'all' => 'All doctors', 'options' => doctor_options($filterDoc ?: null), 'value' => $filterDoc ?: '']], [['label' => 'Recurring Schedules', 'href' => 'schedule-series.php'], ['label' => 'Add Session', 'href' => '?action=add-session', 'primary' => true]]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;width: 100%;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">
                    <?php echo ($where ? 'Filtered Sessions (' . $pager['total'] . ')' : 'All Sessions (' . $totalSessions . ')'); ?>
                </p>
                <?php if ($notice): ?><p role="status" style="margin-left: 45px;"><?php echo h($notice); ?></p><?php endif; ?>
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
                                    <th class="table-headin">Doctor</th>
                                    <th class="table-headin">Scheduled Date &amp; Time</th>
                                    <th class="table-headin">Booked / Maximum</th>
                                    <th class="table-headin">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$sessions): ?>
                                    <?php echo empty_row(5, "We couldn't find any sessions!", 'schedule.php', 'Show all Sessions'); ?>
                                    <?php else: foreach ($sessions as $row): $sid = (int) $row['schedule_id']; ?>
                                        <tr>
                                            <td>
                                                <?php echo hs($row['title'], 30); ?>
                                                <?php if ($row['series_id']): ?><br><small>Recurring</small><?php endif; ?>
                                                <?php if (!$row['is_active']): ?><br><small>Inactive</small><?php endif; ?>
                                            </td>
                                            <td><?php echo hs($row['doctor_name'], 20); ?></td>
                                            <td style="text-align:center;"><?php echo h(fmt_date($row['schedule_date']) . ' ' . fmt_time($row['schedule_time'])); ?></td>
                                            <td style="text-align:center;"><?php echo (int) $row['booked'] . ' / ' . (int) $row['maximum_patients']; ?></td>
                                            <td>
                                                <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center;">
                                                    <a href="?action=view&amp;id=<?php echo $sid; ?>" class="btn-primary-soft btn">View</a>
                                                    <?php if ($row['is_active'] && $row['schedule_date'] >= today()): ?>
                                                        <a href="?action=deactivate&amp;id=<?php echo $sid; ?>" class="btn-primary-soft btn">Deactivate</a>
                                                    <?php endif; ?>
                                                    <a href="?action=drop&amp;id=<?php echo $sid; ?>" class="btn-primary-soft btn">Remove</a>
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

if ($action === 'add-session') {
    $form = flash_get('session_form', ['values' => [], 'error' => null]);
    $v = $form['values'];
    $frequency = $v['frequency'] ?? 'once';
    $frequencyOptions = '';
    foreach (['once' => 'One-time', 'daily' => 'Daily', 'weekly' => 'Weekly on selected days'] as $value => $label) {
        $frequencyOptions .= '<option value="' . $value . '"' . ($frequency === $value ? ' selected' : '') . '>' . $label . '</option>';
    }
    $weekdayInputs = '<fieldset id="weekly-days"><legend>Weekdays</legend>';
    foreach (SCHEDULE_WEEKDAYS as $day => $label) {
        $checked = in_array((string) $day, $v['weekdays'] ?? [], true) ? ' checked' : '';
        $weekdayInputs .= '<label style="display:inline-block;margin:4px 12px 4px 0;"><input type="checkbox" name="weekdays[]" value="' . $day . '"' . $checked . '> ' . h($label) . '</label>';
    }
    $weekdayInputs .= '</fieldset>';
    echo popup_form_open('schedule.php', 'Add New Session', 'add-session.php', $form['error']) . '
                <div class="form-grid">
                    ' . form_row('Session Title', '<input type="text" id="title" name="title" class="input-text" placeholder="e.g. Morning OPD" value="' . h($v['title'] ?? '') . '" maxlength="255" required>', 'title') . '
                    ' . form_row('Select Doctor', '<select id="doctor_id" name="doctor_id" class="box" required><option value="" disabled' . (empty($v['doctor_id']) ? ' selected' : '') . ' hidden>Choose a doctor from the list</option>' . doctor_options(isset($v['doctor_id']) ? (int) $v['doctor_id'] : null) . '</select>', 'doctor_id', true) . '
                    ' . form_row('Maximum Number of Patients', '<input type="number" id="maximum_patients" name="maximum_patients" class="input-text" min="1" max="500" placeholder="The last appointment number for this session" value="' . h($v['maximum_patients'] ?? '') . '" required>', 'maximum_patients', true) . '
                    ' . form_row('Repeat', '<select id="frequency" name="frequency" class="box" required>' . $frequencyOptions . '</select>', 'frequency') . '
                    <div id="weekly-fields" style="grid-column: 1 / -1;">' . $weekdayInputs . '</div>
                    ' . form_row('Date / Start Date', '<input type="date" id="date" name="date" class="input-text" min="' . h(today()) . '" value="' . h($v['date'] ?? '') . '" required>', 'date', true) . '
                    ' . form_row('Session Time', '<input type="time" id="time" name="time" class="input-text" value="' . h($v['time'] ?? '') . '" required>', 'time', true) . '
                </div>' . popup_form_close('schedule.php', 'Add Session');
    ?>
    <script>
        const frequency = document.getElementById('frequency');
        const weeklyFields = document.getElementById('weekly-fields');
        const weeklyDays = document.getElementById('weekly-days');
        function updateWeekdays() {
            const weekly = frequency.value === 'weekly';
            weeklyFields.hidden = !weekly;
            weeklyDays.disabled = !weekly;
        }
        frequency.addEventListener('change', updateWeekdays);
        updateWeekdays();
    </script>
    <?php
} elseif ($action === 'session-added') {
    $title = flash_get('session_title', '');
    echo popup_message('Session added.', $title !== '' ? hs($title, 40) . ' was scheduled.' : '', 'schedule.php');
} elseif ($action === 'deactivate') {
    $session = db_one('SELECT title, schedule_date FROM schedules WHERE schedule_id = ? AND is_active = 1', 'i', [$id]);
    if ($session !== null) {
        echo popup_confirm(
            'Deactivate Session',
            hs($session['title'], 40) . ' on ' . h(fmt_date($session['schedule_date'])) . ' will close to new bookings. Existing appointments will stay booked.',
            'deactivate-schedule.php',
            ['id' => $id, 'scope' => 'session'],
            'schedule.php',
            'Deactivate'
        );
    }
} elseif ($action === 'drop') {
    $session = db_one('SELECT title FROM schedules WHERE schedule_id = ?', 'i', [$id]);
    if ($session !== null) {
        echo popup_confirm(
            'Are you sure?',
            'You want to delete this session<br>(' . hs($session['title'], 40) . ').<br>All appointments in it will also be cancelled.',
            'delete-session.php',
            ['id' => $id],
            'schedule.php'
        );
    }
} elseif ($action === 'view') {
    echo session_details_popup($id, 'schedule.php');
}

page_end();
