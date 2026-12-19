<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);

$keyword = get_str('search');
$totalPatients = (int) db_value('SELECT COUNT(*) FROM patients');

if ($keyword !== '') {
    $like = '%' . like_escape($keyword) . '%';
    $pager = paginate((int) db_value('SELECT COUNT(*) FROM patients WHERE patient_email = ? OR patient_name LIKE ?', 'ss', [$keyword, $like]));
    $patients = db_all('SELECT * FROM patients WHERE patient_email = ? OR patient_name LIKE ? ORDER BY patient_name, patient_id' . sql_limit($pager), 'ss', [$keyword, $like]);
} else {
    $pager = paginate($totalPatients);
    $patients = db_all('SELECT * FROM patients ORDER BY patient_id DESC' . sql_limit($pager));
}
page_start('Patients');
layout_start(ROLE_ADMIN, 'patient.php', $account, 'Patients');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([['type' => 'search', 'name' => 'search', 'label' => 'Search', 'placeholder' => 'Name or email', 'value' => $keyword]], [['label' => 'Book Appointment', 'href' => 'appointment.php?action=add', 'primary' => true]]); ?>
        <tr>
            <td colspan="4" style="padding-top:10px;">
                <p class="heading-main12" style="margin-left: 45px;font-size:18px;color:rgb(49, 49, 49)">
                    <?php echo $keyword !== '' ? 'Search results for "' . h($keyword) . '" (' . $pager['total'] . ')' : 'All Patients (' . $totalPatients . ')'; ?>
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
                                    <?php echo empty_row(6, "We couldn't find anything matching your search!", 'patient.php', 'Show all Patients'); ?>
                                    <?php else: foreach ($patients as $row): ?>
                                        <tr>
                                            <td> &nbsp;<?php echo hs($row['patient_name'], 35); ?></td>
                                            <td><?php echo h(mask_aadhaar($row['aadhaar_number'])); ?></td>
                                            <td><?php echo h(fmt_mobile($row['patient_phone_number'])); ?></td>
                                            <td><?php echo hs($row['patient_email'], 24); ?></td>
                                            <td><?php echo h(fmt_date($row['date_of_birth'])); ?></td>
                                            <td>
                                                <div style="display:flex;justify-content: center;">
                                                    <a href="?action=view&amp;id=<?php echo (int) $row['patient_id']; ?>" class="non-style-link"><button class="btn-primary-soft btn button-icon btn-view" style="padding-left: 40px;padding-top: 12px;padding-bottom: 12px;margin-top: 10px;"><span class="tn-in-text">View</span></button></a>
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
    echo patient_details_popup(get_int('id'), 'patient.php');
}

page_end();
