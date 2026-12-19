<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
page_start('Settings');
layout_start(ROLE_PATIENT, 'settings.php', $account, 'Settings');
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
        'You want to permanently delete your account<br>(' . hs($account['name'], 40) . ').<br>All your bookings will also be cancelled.',
        'delete-account.php',
        [],
        'settings.php'
    );
} elseif ($action === 'view') {
    echo patient_details_popup($account['id'], 'settings.php');
} elseif ($action === 'edit') {
    $defaults = [
        'name' => $account['patient_name'],
        'email' => $account['patient_email'],
        'aadhaar' => $account['aadhaar_number'],
        'tele' => $account['patient_phone_number'],
        'address' => $account['patient_address'],
    ];
    $form = flash_get('patient_form', ['values' => $defaults, 'error' => null]);
    $v = $form['values'];

    echo popup_form_open('settings.php', 'Edit Account Details', 'edit-user.php', $form['error'], 'md', 'Patient ID: P-' . (int) $account['id']) . '
                <div class="form-grid">
                    ' . form_row('Name', '<input type="text" id="name" name="name" class="input-text" placeholder="Full Name" value="' . h($v['name'] ?? '') . '" maxlength="255" required>', 'name') . '
                    ' . form_row('Email', '<input type="email" id="email" name="email" class="input-text" placeholder="Email Address" value="' . h($v['email'] ?? '') . '" maxlength="255" required>', 'email', true) . '
                    ' . form_row('Mobile Number', '<input type="tel" id="tele" name="tele" class="input-text" placeholder="e.g. +91 98765 43210" value="' . h($v['tele'] ?? '') . '" pattern="' . h(MOBILE_PATTERN) . '" title="' . h(MOBILE_HINT) . '" required>', 'tele', true) . '
                    ' . form_row('Aadhaar Number (optional)', '<input type="text" id="aadhaar" name="aadhaar" class="input-text" placeholder="12-digit Aadhaar Number" value="' . h($v['aadhaar'] ?? '') . '" inputmode="numeric" pattern="' . h(AADHAAR_PATTERN) . '" title="12-digit Aadhaar number">', 'aadhaar') . '
                    ' . form_row('Address', '<input type="text" id="address" name="address" class="input-text" placeholder="House No., Street, City, State, PIN Code" value="' . h($v['address'] ?? '') . '" maxlength="255" required>', 'address') . '
                    ' . form_row('New Password', '<input type="password" id="password" name="password" class="input-text" placeholder="New Password" minlength="' . PASSWORD_MIN_LENGTH . '" autocomplete="new-password">', 'password', true, 'Leave blank to keep the current password.') . '
                    ' . form_row('Confirm New Password', '<input type="password" id="cpassword" name="cpassword" class="input-text" placeholder="Confirm New Password" minlength="' . PASSWORD_MIN_LENGTH . '" autocomplete="new-password">', 'cpassword', true) . '
                </div>' . popup_form_close('settings.php', 'Save Changes');
} elseif ($action === 'edited') {
    echo popup_message('Changes saved successfully!', 'If you changed your email address, use the new one the next time you log in.', 'settings.php');
}

page_end();
