<?php require dirname(__DIR__) . '/app/login_employee.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employeelogin.css')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/css/employeelogin.css') ?>">
    <title>Employee Login | Smart Petitioned Subject Management System</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
</head>
<body>

    <div class="main">
        <div class="login_card">
            <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo">
            <h2>Petition Management Portal</h2>
            <h4>Eastern Visayas State University</h4>
            <div class="userinput"><?php messages($error); ?>
                <h2>Sign In</h2>
                <form action="employee_login.php" method="post">
<?= csrf_field() ?>
                    <input type="text" name="user" id="user" placeholder="Email or username" autocomplete="username" required>
                    <div class="password">
                        <input type="password" name="password" id="password" placeholder="Password" autocomplete="current-password" required>
                        <img class="toggle_password" src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="Toggle password" onclick="togglePassword()">
                    </div>
                    <div class="forgotpass">
                        <a href="employee_forgotpass.php">Forgot password?</a>
                    </div>
                    <div class="clicker">
                        <button type="submit">Login</button>
                    </div>
                </form>
            </div>
            <div class="backpage">
                <a href="<?= e(url('/index.php')) ?>">⬅ Back to Homepage</a>
            </div>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/showpass.js')) ?>"></script>
    
</body>
</html>
