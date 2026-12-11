<?php
require_once __DIR__ . '/app/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/index.css')) ?>?v=<?= filemtime(__DIR__ . '/assets/css/index.css') ?>">
    <title>Smart Petitioned Subject Management System | EVSU<</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>

    <div class="main">
        <div class="main2">
            <header>
                <img src="./assets/image/evsu_head.png" alt="evsuhead">
            </header>
        </div>
        <div class="title">
            <h1>Smart Petitioned Subject Management System</h1>
        </div>
        <div class="main3">
            <a class="student" href="<?= e(url('/student/student_login.php')) ?>">
                <img src="<?= e(url('/assets/icons/student.png')) ?>" alt="student">
                <h3>Student Login</h3>
            </a>
            <div class="employee" onclick="employeePage()">
                <img src="<?= e(url('/assets/icons/employee.png')) ?>" alt="employee">
                <h3>Employee Login</h3>
            </div>
        </div>
        <footer>
            <p>© 2026 Smart Petitioned Subject Management System</p>
            <p>Eastern Visayas State University</p>
        </footer>
    </div>
    
    <section class="login-preview" hidden aria-label="Loading Student Login">
        <div class="preview-card">
            <div aria-hidden="true">
            <i class="preview-logo"></i><i class="preview-title"></i><i class="preview-subtitle"></i>
            <div class="preview-tabs"><i></i><i></i></div>
            <i class="preview-heading"></i>
            <i class="preview-label"></i><i class="preview-input"></i>
            <i class="preview-label short"></i><i class="preview-input"></i>
            <i class="preview-forgot"></i><i class="preview-submit"></i>
            </div>
            <a class="preview-back" href="<?= e(url('/index.php')) ?>">← Back to Homepage</a>
        </div>
    </section>
    <script src="<?= e(asset_url('/assets/js/student_login_transition.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
</body>
</html>
