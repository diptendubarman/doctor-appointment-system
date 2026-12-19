<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);

$keyword = get_str('search');
$filterSpec = get_int('specialty');

$where = [];
$types = '';
$params = [];
if ($keyword !== '') {
    $where[] = '(doctors.doctor_email = ? OR doctors.doctor_name LIKE ? OR specialties.specialty_name LIKE ?)';
    $types .= 'sss';
    array_push($params, $keyword, '%' . like_escape($keyword) . '%', '%' . like_escape($keyword) . '%');
}
if ($filterSpec > 0) {
    $where[] = 'doctors.specialty_id = ?';
    $types .= 'i';
    $params[] = $filterSpec;
}
$filtered = (bool) $where;

$from = ' FROM doctors LEFT JOIN specialties ON specialties.specialty_id = doctors.specialty_id'
    . ($filtered ? ' WHERE ' . implode(' AND ', $where) : '');
$pager = paginate((int) db_value('SELECT COUNT(*)' . $from, $types, $params));
$doctors = db_all(
    'SELECT doctors.doctor_id, doctors.doctor_name, doctors.doctor_email, doctors.consultation_fee, specialties.specialty_name' . $from . ' ORDER BY doctors.doctor_name, doctors.doctor_id' . sql_limit($pager),
    $types,
    $params
);
page_start('All Doctors');
layout_start(ROLE_PATIENT, 'doctors.php', $account, 'All Doctors');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'search', 'name' => 'search', 'label' => 'Search', 'placeholder' => 'Name or email', 'value' => $keyword], ['type' => 'select', 'name' => 'specialty', 'label' => 'Specialty', 'all' => 'All specialties', 'options' => specialty_options($filterSpec ?: null), 'value' => $filterSpec ?: '']], [['label' => 'Book a Session', 'href' => 'schedule.php', 'primary' => true]]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">
                    <?php echo ($filtered ? 'Filtered' : 'All') . ' Doctors (' . $pager['total'] . ')'; ?>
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
                                    <?php else: foreach ($doctors as $row): ?>
                                        <tr>
                                            <td> &nbsp;<?php echo hs($row['doctor_name'], 30); ?></td>
                                            <td><?php echo hs($row['doctor_email'], 24); ?></td>
                                            <td><?php echo hs($row['specialty_name'] ?? 'Not set', 24); ?></td>
                                            <td style="text-align:center;"><?php echo h(fmt_fee($row['consultation_fee'])); ?></td>
                                            <td>
                                                <div style="display:flex;justify-content: center;">
                                                    <a href="?action=view&amp;id=<?php echo (int) $row['doctor_id']; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-view" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">View</span></button></a>
                                                    &nbsp;&nbsp;&nbsp;
                                                    <a href="schedule.php?search=<?php echo urlencode($row['doctor_email']); ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon button-icon-mask btn-session" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">Sessions</span></button></a>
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
    echo doctor_details_popup(get_int('id'), 'doctors.php');
}

page_end();
