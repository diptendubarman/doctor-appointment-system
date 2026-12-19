<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Already logged in? Go straight to the dashboard.
if (!empty($_SESSION['user']) && !empty($_SESSION['user_type'])) {
    redirect(dashboard_for($_SESSION['user_type']));
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_with_csrf();

    $email = post_str('useremail');
    $password = (string) ($_POST['userpassword'] ?? '');
    $invalid = 'Invalid email or password.';

    $type = db_value('SELECT user_type FROM web_users WHERE email = ?', 's', [$email]);
    $tables = [
        ROLE_ADMIN => ['admins', 'administrator_email', 'administrator_password_hash'],
        ROLE_DOCTOR => ['doctors', 'doctor_email', 'doctor_password_hash'],
        ROLE_PATIENT => ['patients', 'patient_email', 'patient_password_hash'],
    ];

    if ($type === null || !isset($tables[$type])) {
        // Take as long as a real check, so response time does not reveal which emails exist.
        password_verify($password, '$2y$10$IRVy0Htp5l6QiZKbuNIutefZX.veum/3Uw75c8xSO/XGcLlmBoi7i');
        $error = $invalid;
    } else {
        [$table, $emailCol, $passCol] = $tables[$type];
        // Table and column names come from the fixed list above, never from user input.
        $stored = db_value("SELECT `$passCol` FROM `$table` WHERE `$emailCol` = ?", 's', [$email]);

        if (!password_matches($password, $stored)) {
            $error = $invalid;
        } else {
            if (password_should_upgrade($stored)) {
                db_exec("UPDATE `$table` SET `$passCol` = ? WHERE `$emailCol` = ?", 'ss', [hash_password($password), $email]);
            }
            login_user($email, $type);
            redirect(dashboard_for($type));
        }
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
    <link rel="stylesheet" href="css/login.css">
    <link rel="stylesheet" href="css/responsive.css">
    <title>Login | <?php echo h(APP_NAME); ?></title>
</head>

<body class="auth-page">
    <center>
        <div class="container">
            <form action="" method="POST">
                <?php echo csrf_field(); ?>
                <table border="0" style="margin: 0;padding: 0;width: 60%;">
                    <tr>
                        <td>
                            <p class="header-text">Welcome Back!</p>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <p class="sub-text">Log in with your details to continue</p>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td">
                            <label for="useremail" class="form-label">Email: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td">
                            <input type="email" id="useremail" name="useremail" class="input-text" placeholder="Email Address" value="<?php echo h($email); ?>" required autocomplete="username">
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td">
                            <label for="userpassword" class="form-label">Password: </label>
                        </td>
                    </tr>
                    <tr>
                        <td class="label-td">
                            <input type="password" id="userpassword" name="userpassword" class="input-text" placeholder="Password" required autocomplete="current-password">
                        </td>
                    </tr>
                    <tr>
                        <td><br>
                            <?php echo form_error($error); ?>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <input type="submit" value="Login" class="login-btn btn-primary btn">
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <br>
                            <label class="sub-text" style="font-weight: 280;">Don't have an account&#63; </label>
                            <a href="signup.php" class="hover-link1 non-style-link">Sign Up</a>
                            <br><br><br>
                        </td>
                    </tr>
                </table>
            </form>
        </div>
    </center>
</body>

</html>