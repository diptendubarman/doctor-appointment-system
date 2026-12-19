<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);

$keyword = get_str('search');
$totalDoctors = (int) db_value('SELECT COUNT(*) FROM doctors');
$filterSpec = get_int('specialty');

$where = [];
$types = '';
$params = [];
if ($keyword !== '') {
    $where[] = '(doctors.doctor_email = ? OR doctors.doctor_name LIKE ?)';
    $types .= 'ss';
    array_push($params, $keyword, '%' . like_escape($keyword) . '%');
}
if ($filterSpec > 0) {
    $where[] = 'doctors.specialty_id = ?';
    $types .= 'i';
    $params[] = $filterSpec;
}
$filtered = (bool) $where;

$from = ' FROM doctors LEFT JOIN specialties ON specialties.specialty_id = doctors.specialty_id'
    . ($filtered ? ' WHERE ' . implode(' AND ', $where) : '');
$pager = paginate($filtered ? (int) db_value('SELECT COUNT(*)' . $from, $types, $params) : $totalDoctors);
$doctors = db_all(
    'SELECT doctors.doctor_id, doctors.doctor_name, doctors.doctor_email, doctors.consultation_fee, specialties.specialty_name'
        . $from
        . ($filtered ? ' ORDER BY doctors.doctor_name, doctors.doctor_id' : ' ORDER BY doctors.doctor_id DESC')
        . sql_limit($pager),
    $types,
    $params
);
page_start('Doctors');
layout_start(ROLE_ADMIN, 'doctors.php', $account, 'Doctors');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'search', 'name' => 'search', 'label' => 'Search', 'placeholder' => 'Name or email', 'value' => $keyword], ['type' => 'select', 'name' => 'specialty', 'label' => 'Specialty', 'all' => 'All specialties', 'options' => specialty_options($filterSpec ?: null), 'value' => $filterSpec ?: '']], [['label' => 'Add Doctor', 'href' => '?action=add', 'primary' => true]]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">
                    <?php echo $filtered ? 'Filtered Doctors (' . $pager['total'] . ')' : 'All Doctors (' . $totalDoctors . ')'; ?>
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
                                    <th class="table-headin">Doctor Name</th>
                                    <th class="table-headin">Email</th>
                                    <th class="table-headin">Specialty</th>
                                    <th class="table-headin">Consultation Fee</th>
                                    <th class="table-headin">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$doctors): ?>
                                    <?php echo empty_row(5, "We couldn't find anything matching your search!", 'doctors.php', 'Show all Doctors'); ?>
                                    <?php else: foreach ($doctors as $row): $doctor_id = (int) $row['doctor_id']; ?>
                                        <tr>
                                            <td> &nbsp;<?php echo hs($row['doctor_name'], 30); ?></td>
                                            <td><?php echo hs($row['doctor_email'], 24); ?></td>
                                            <td><?php echo hs($row['specialty_name'] ?? 'Not set', 24); ?></td>
                                            <td style="text-align:center;"><?php echo h(fmt_fee($row['consultation_fee'])); ?></td>
                                            <td>
                                                <div style="display:flex;justify-content: center;">
                                                    <a href="?action=edit&amp;id=<?php echo $doctor_id; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-edit" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">Edit</span></button></a>
                                                    &nbsp;&nbsp;&nbsp;
                                                    <a href="?action=view&amp;id=<?php echo $doctor_id; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-view" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">View</span></button></a>
                                                    &nbsp;&nbsp;&nbsp;
                                                    <a href="?action=drop&amp;id=<?php echo $doctor_id; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-delete" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">Remove</span></button></a>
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
    $doctor = db_one('SELECT doctor_name FROM doctors WHERE doctor_id = ?', 'i', [$id]);
    if ($doctor !== null) {
        echo popup_confirm(
            'Are you sure?',
            'You want to delete this doctor<br>(' . hs($doctor['doctor_name'], 40) . ').<br>Their sessions and appointments will also be deleted.',
            'delete-doctor.php',
            ['id' => $id],
            'doctors.php'
        );
    }
} elseif ($action === 'view') {
    echo doctor_details_popup($id, 'doctors.php');
} elseif ($action === 'add') {
    $form = flash_get('doctor_form', ['values' => [], 'error' => null]);
    echo doctor_form_popup('Add New Doctor', 'add-new.php', $form['values'], $form['error'], 'doctors.php', false, 'Add');
} elseif ($action === 'added') {
    echo popup_message('New doctor added successfully!', '', 'doctors.php');
} elseif ($action === 'edit') {
    $doctor = db_one('SELECT * FROM doctors WHERE doctor_id = ?', 'i', [$id]);
    if ($doctor === null) {
        echo popup_message('Not found', 'This doctor could not be found.', 'doctors.php');
    } else {
        $form = flash_get('doctor_form', ['values' => doctor_form_values($doctor), 'error' => null]);
        echo doctor_form_popup('Edit Doctor Details (ID: ' . $id . ')', 'edit-doc.php?id=' . $id, $form['values'], $form['error'], 'doctors.php', true, 'Save');
    }
} elseif ($action === 'edited') {
    echo popup_message('Changes saved successfully!', '', 'doctors.php');
}

page_end();
