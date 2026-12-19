<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
page_start('Settings');
layout_start(ROLE_DOCTOR, 'settings.php', $account, 'Settings');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([], [['label' => 'View Account', 'href' => '?action=view', 'icon' => 'view-iceblue.svg'], ['label' => 'Edit Account', 'href' => '?action=edit', 'icon' => 'edit-white.svg', 'primary' => true]]); ?>
        <tr>
            <td colspan="4">
                <center>
                    <table class="filter-container settings-list" style="border: none;" border="0">
                        <tr>
                            <td colspan="4">
                                <p style="font-size: 20px">&nbsp;</p>
                            </td>
                        </tr>
                        <tr>
                            <td style="width: 25%;">
                                <a href="?action=edit" class="non-style-link">
                                    <div class="dashboard-items setting-tabs" style="padding:20px;margin:auto;width:95%;display: flex">
                                        <div class="btn-icon-back dashboard-icons-setting" style="background-image: url('../img/icons/doctors-hover.svg');"></div>
                                        <div>
                                            <div class="h1-dashboard">Account Settings &nbsp;</div><br>
                                            <div class="h3-dashboard" style="font-size: 15px;">Edit your account details and change your password</div>
                                        </div>
                                    </div>
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="4">
                                <p style="font-size: 5px">&nbsp;</p>
                            </td>
                        </tr>
                        <tr>
                            <td style="width: 25%;">
                                <a href="?action=view" class="non-style-link">
                                    <div class="dashboard-items setting-tabs" style="padding:20px;margin:auto;width:95%;display: flex;">
                                        <div class="btn-icon-back dashboard-icons-setting" style="background-image: url('../img/icons/view-iceblue.svg');"></div>
                                        <div>
                                            <div class="h1-dashboard">View Account Details</div><br>
                                            <div class="h3-dashboard" style="font-size: 15px;">View the personal information in your account</div>
                                        </div>
                                    </div>
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="4">
                                <p style="font-size: 5px">&nbsp;</p>
                            </td>
                        </tr>
                        <tr>
                            <td style="width: 25%;">
                                <a href="?action=drop" class="non-style-link">
                                    <div class="dashboard-items setting-tabs" style="padding:20px;margin:auto;width:95%;display: flex;">
                                        <div class="btn-icon-back dashboard-icons-setting" style="background-image: url('../img/icons/patients-hover.svg');"></div>
                                        <div>
                                            <div class="h1-dashboard" style="color: #ff5050;">Delete Account</div><br>
                                            <div class="h3-dashboard" style="font-size: 15px;">Permanently remove your account</div>
                                        </div>
                                    </div>
                                </a>
                            </td>
                        </tr>
                    </table>
                </center>
            </td>
        </tr>
    </table>
</main>
<?php
layout_end();

$action = get_str('action');

if ($action === 'drop') {
    echo popup_confirm(
        'Are you sure?',
        'You want to permanently delete your account<br>(' . hs($account['name'], 40) . ').<br>Your sessions and their appointments will also be deleted.',
        'delete-account.php',
        [],
        'settings.php'
    );
} elseif ($action === 'view') {
    echo doctor_details_popup($account['id'], 'settings.php');
} elseif ($action === 'edit') {
    $form = flash_get('doctor_form', ['values' => doctor_form_values($account), 'error' => null]);
    echo doctor_form_popup('Edit Account Details', 'edit-doc.php', $form['values'], $form['error'], 'settings.php', true, 'Save');
} elseif ($action === 'edited') {
    echo popup_message('Changes saved successfully!', 'If you changed your email address, use the new one the next time you log in.', 'settings.php');
}

page_end();
