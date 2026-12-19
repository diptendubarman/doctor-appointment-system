<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!empty($_SESSION['user']) && !empty($_SESSION['user_type'])) {
    redirect(dashboard_for($_SESSION['user_type']));
}

// Step 1 (signup.php) must be completed first.
if (empty($_SESSION['personal'])) {
    redirect('signup.php');
}

$error = null;
$email = '';
$tele = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_with_csrf();

    $personal = $_SESSION['personal'];
    $email = post_str('newemail');
    $tele = post_str('tele');

    [$clean, $error] = validate_new_patient([
        'name' => $personal['fname'] . ' ' . $personal['lname'],
        'email' => $email,
        'tele' => $tele,
        'address' => $personal['address'],
        'aadhaar' => $personal['aadhaar'],
        'dob' => $personal['dob'],
        'password' => (string) ($_POST['newpassword'] ?? ''),
        'cpassword' => (string) ($_POST['cpassword'] ?? ''),
    ]);

    if ($error === null) {
        db()->begin_transaction();
        try {
            insert_patient($clean);
            db()->commit();
        } catch (mysqli_sql_exception $e) {
            db()->rollback();
            throw $e;
        }

        unset($_SESSION['personal']);
        login_user($email, ROLE_PATIENT);
        redirect('patient/index.php');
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
    <title>Create Account | <?php echo h(APP_NAME); ?></title>
</head>

<body class="auth-page">
    <center>
        <div class="container">
            <form action="" method="POST">
                <?php echo csrf_field(); ?>
                <table border="0" style="width: 69%;">
                    <tr>
                        <td colspan="2">
                            <p class="header-text">Let's Get Started</p>
                            <p class="sub-text">Almost done! Now create your user account.</p>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="newemail" class="form-label">Email: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <input type="email" id="newemail" name="newemail" class="input-text" placeholder="Email Address" value="<?php echo h($email); ?>" maxlength="255" required autocomplete="email">
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="tele" class="form-label">Mobile Number: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <input type="tel" id="tele" name="tele" class="input-text" placeholder="e.g. +91 98765 43210" value="<?php echo h($tele); ?>" pattern="<?php echo h(MOBILE_PATTERN); ?>" title="<?php echo h(MOBILE_HINT); ?>" required autocomplete="tel">
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="newpassword" class="form-label">Create New Password: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <input type="password" id="newpassword" name="newpassword" class="input-text" placeholder="New Password (at least <?php echo PASSWORD_MIN_LENGTH; ?> characters)" minlength="<?php echo PASSWORD_MIN_LENGTH; ?>" required autocomplete="new-password">
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <label for="cpassword" class="form-label">Confirm Password: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td" colspan="2">
                            <input type="password" id="cpassword" name="cpassword" class="input-text" placeholder="Confirm Password" minlength="<?php echo PASSWORD_MIN_LENGTH; ?>" required autocomplete="new-password">
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <?php echo form_error($error); ?>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <input type="reset" value="Reset" class="login-btn btn-primary-soft btn">
                        </td>
                        <td>
                            <input type="submit" value="Sign Up" class="login-btn btn-primary btn">
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <br>
                            <a href="signup.php" class="hover-link1 non-style-link">&larr; Edit personal details</a>
                            &nbsp;&middot;&nbsp;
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