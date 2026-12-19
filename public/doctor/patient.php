<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
$doctor_id = $account['id'];

$keyword = get_str('search');
$showAll = get_str('showonly') === 'all';

// "My patients" = patients who have booked at least one of this doctor's sessions.
$myPatientsFilter = 'patients.patient_id IN (SELECT appointments.patient_id FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id WHERE schedules.doctor_id = ?)';

$where = [];
$types = '';
$params = [];
if (!$showAll) {
    $where[] = $myPatientsFilter;
    $types .= 'i';
    $params[] = $doctor_id;
}
if ($keyword !== '') {
    $where[] = '(patients.patient_email = ? OR patients.patient_name LIKE ?)';
    $types .= 'ss';
    $params[] = $keyword;
    $params[] = '%' . like_escape($keyword) . '%';
}

$from = ' FROM patients' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
$pager = paginate((int) db_value('SELECT COUNT(*)' . $from, $types, $params));
$patients = db_all(
    'SELECT patients.*' . $from . ' ORDER BY patients.patient_name, patients.patient_id' . sql_limit($pager),
    $types,
    $params
);
page_start('My Patients');
layout_start(ROLE_DOCTOR, 'patient.php', $account, 'My Patients');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'search', 'name' => 'search', 'label' => 'Search', 'placeholder' => 'Name or email', 'value' => $keyword], ['type' => 'select', 'name' => 'showonly', 'label' => 'Show', 'all' => 'My patients only', 'options' => '<option value="all"' . ($showAll ? ' selected' : '') . '>All patients</option>', 'value' => $showAll ? 'all' : '']], [['label' => 'My Appointments', 'href' => 'appointment.php', 'icon' => 'book-hover.svg']]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">
                    <?php echo ($showAll ? 'All' : 'My') . ' Patients (' . $pager['total'] . ')'; ?>
                </p>
            </td>
        </tr>
        <tr>
            <td colspan="4">
                <center>
                    <div class="abc scroll">
                        <table width="93%" class="sub-table scrolldown data-table" style="border-spacing:0;">
                            <thead>
                                <tr>
                                    <th class="table-headin">Name</th>
                                    <th class="table-headin">Aadhaar</th>
                                    <th class="table-headin">Mobile Number</th>
                                    <th class="table-headin">Email</th>
                                    <th class="table-headin">Date of Birth</th>
                                    <th class="table-headin">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$patients): ?>
                                    <?php echo empty_row(6, "We couldn't find any patients!", 'patient.php', 'Show my Patients'); ?>
                                    <?php else: foreach ($patients as $row): ?>
                                        <tr>
                                            <td> &nbsp;<?php echo hs($row['patient_name'], 35); ?></td>
                                            <td><?php echo h(mask_aadhaar($row['aadhaar_number'])); ?></td>
                                            <td><?php echo h(fmt_mobile($row['patient_phone_number'])); ?></td>
                                            <td><?php echo hs($row['patient_email'], 24); ?></td>
                                            <td><?php echo h(fmt_date($row['date_of_birth'])); ?></td>
                                            <td>
                                                <div style="display:flex;justify-content: center;">
                                                    <a href="?action=view&amp;id=<?php echo (int) $row['patient_id'] . ($showAll ? '&amp;showonly=all' : ''); ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-view" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">View</span></button></a>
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

if (get_str('action') === 'view') {
    echo patient_details_popup(get_int('id'), $showAll ? 'patient.php?showonly=all' : 'patient.php');
}

page_end();
