<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!empty($_SESSION['user']) && !empty($_SESSION['user_type'])) {
    redirect(dashboard_for($_SESSION['user_type']));
}

$error = null;
$values = $_SESSION['personal'] ?? ['fname' => '', 'lname' => '', 'address' => '', 'aadhaar' => '', 'dob' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_with_csrf();

    $values = [
        'fname' => post_str('fname'),
        'lname' => post_str('lname'),
        'address' => post_str('address'),
        'aadhaar' => post_str('aadhaar'),
        'dob' => post_str('dob'),
    ];
    $aadhaar = normalize_aadhaar($values['aadhaar']);
    $dob = parse_date($values['dob']);

    if ($values['fname'] === '' || $values['lname'] === '' || $values['address'] === '') {
        $error = 'Please fill in your name and address.';
    } elseif (mb_strlen($values['fname'] . ' ' . $values['lname']) > 255 || mb_strlen($values['address']) > 255) {
        $error = 'Your name or address is too long.';
    } elseif ($aadhaar === null) {
        $error = 'Please enter a valid 12-digit Aadhaar number, or leave it blank.';
    } elseif ($dob === null || $dob > today() || $dob < '1900-01-01') {
        $error = 'Please enter a valid date of birth.';
    } else {
        $values['aadhaar'] = $aadhaar;
        $values['dob'] = $dob;
        $_SESSION['personal'] = $values;
        redirect('create-account.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en-IN">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/animations.css">
    <link rel="stylesheet" href="css/main.css">
    <link rel="stylesheet" href="css/signup.css">
    <link rel="stylesheet" href="css/responsive.css">
    <title>Sign Up | <?php echo h(APP_NAME); ?></title>
</head>

<body class="auth-page">
    <center>
        <div class="container">
            <form action="" method="POST">
                <?php echo csrf_field(); ?>
                <table border="0">
                    <tr>
                        <td colspan="2">
                            <p class="header-text">Let's Get Started</p>
                            <p class="sub-text">Add your personal details to continue</p>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="fname" class="form-label">Name: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td">
                            <input type="text" id="fname" name="fname" class="input-text" placeholder="First Name" value="<?php echo h($values['fname']); ?>" maxlength="120" required autocomplete="given-name">
                        </td>
                        <td class="label-td">
                            <input type="text" name="lname" class="input-text" placeholder="Last Name" value="<?php echo h($values['lname']); ?>" maxlength="120" required autocomplete="family-name">
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="address" class="form-label">Address: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <input type="text" id="address" name="address" class="input-text" placeholder="House No., Street, City, State, PIN Code" value="<?php echo h($values['address']); ?>" maxlength="255" required autocomplete="street-address">
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="aadhaar" class="form-label">Aadhaar Number (optional): </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <input type="text" id="aadhaar" name="aadhaar" class="input-text" placeholder="12-digit Aadhaar Number" value="<?php echo h($values['aadhaar']); ?>" inputmode="numeric" pattern="<?php echo h(AADHAAR_PATTERN); ?>" title="12-digit Aadhaar number, e.g. 2345 6789 0123">
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="dob" class="form-label">Date of Birth: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <input type="date" id="dob" name="dob" class="input-text" value="<?php echo h($values['dob']); ?>" max="<?php echo h(today()); ?>" required>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <?php echo form_error($error); ?>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <input type="reset" value="Reset" class="login-btn btn-primary-soft btn">
                        </td>
                        <td>
                            <input type="submit" value="Next" class="login-btn btn-primary btn">
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <br>
                            <label class="sub-text" style="font-weight: 280;">Already have an account&#63; </label>
                            <a href="login.php" class="hover-link1 non-style-link">Login</a>
                            <br><br><br>
                        </td>
                    </tr>
                </table>
            </form>
        </div>
    </center>
</body>

</html>