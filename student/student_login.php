<?php require dirname(__DIR__) . '/app/login_student.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/studentlogin.css')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/css/studentlogin.css') ?>">
    <title>Student Login | Smart Petitioned Subject Management System</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>

    <div class="main">
        <div class="login_card">
            <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo">
            <h2>Student Petition Portal</h2>
            <h4>Eastern Visayas State University</h4>
            <div class="userinput"><?php messages($error); ?>
                <nav class="auth_tabs" aria-label="Student authentication">
                    <a href="?mode=login" <?= $mode === 'login' ? 'aria-current="page"' : '' ?>>LOGIN</a>
                    <a href="?mode=signup" <?= $mode === 'signup' ? 'aria-current="page"' : '' ?>>SIGN UP</a>
                </nav>
                <h2><?= e(['login'=>'Login', 'signup'=>'Sign Up', 'otp'=>'Email Sign In', 'setup'=>'Set Up Password'][$mode]) ?></h2>
                <form action="student_login.php" method="post">
<?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= e($mode) ?>">
                    <?php if ($mode !== 'login'): ?>
                    <label class="auth_field_label" for="evsuemail"><?= $mode === 'signup' ? 'Email Address' : 'EVSU Email Address' ?></label>
                    <input type="email" name="evsuemail" id="evsuemail" placeholder="<?= $requireEvsuEmail ? 'Enter EVSU Email Address' : 'Enter Email Address' ?>" autocomplete="email" maxlength="254" value="<?= e(post('evsuemail')) ?>" <?= $requireEvsuEmail ? 'pattern="^[^@\\s]+@evsu\\.edu\\.ph$" title="Registration requires an official EVSU email address (@evsu.edu.ph)."' : '' ?> required>
                    <?php endif; ?>
                    <?php if ($mode !== 'otp'): ?>
                    <label class="auth_field_label" for="student_number"><?= $mode === 'login' ? 'Student ID Number or Email' : 'Student ID Number' ?></label>
                    <input type="text" name="student_number" id="student_number" placeholder="<?= $mode === 'login' ? 'Enter Student ID Number or Email' : 'Enter Student ID Number' ?>" autocomplete="username" maxlength="<?= $mode === 'login' ? '254' : '30' ?>" value="<?= e(post('student_number')) ?>" required>
                    <label class="auth_field_label" for="password">Password</label>
                    <div class="student_password">
                        <input type="password" name="password" id="password" placeholder="Enter Password" autocomplete="<?= $mode === 'login' ? 'current-password' : 'new-password' ?>" <?= $mode !== 'login' ? 'minlength="12" maxlength="72"' : '' ?> required>
                        <button class="password_toggle" type="button" aria-controls="password" aria-pressed="false" aria-label="Show password">
                            <img src="<?= e(url('/assets/icons/showpass.png')) ?>" data-show-src="<?= e(url('/assets/icons/showpass.png')) ?>" data-hide-src="<?= e(url('/assets/icons/hidepass.png')) ?>" alt="" aria-hidden="true">
                        </button>
                    </div>
                    <?php endif; ?>
                    <?php if ($mode === 'login'): ?>
                    <div class="forgot_password"><a href="<?= e(url('/student/student_forgotpass.php')) ?>">Forgot Password?</a></div>
                    <?php endif; ?>
                    <div class="clicker">
                        <button type="submit"><?= $mode === 'login' ? 'LOGIN' : 'Send OTP' ?></button>
                    </div>
                </form>
            </div>
        <div class="backpage">
            <a href="<?= e(url('/index.php')) ?>">⬅ Back to Homepage</a>
        </div>
        </div>
    </div>

<script src="<?= e(url('/assets/js/student_auth.js')) ?>"></script>
</body>
</html>
