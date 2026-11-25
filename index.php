<?php
require_once __DIR__ . '/app/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="./assets/icons/evsu_logo.png" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/index.css')) ?>?v=<?= filemtime(__DIR__ . '/assets/css/index.css') ?>">
    <title>Smart Petitioned Subject Management System | EVSU<</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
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
            <div class="student" onclick="studentPage()">
                <img src="<?= e(url('/assets/icons/student.png')) ?>" alt="student">
                <h3>Student Login</h3>
            </div>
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
    
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
</body>
</html>
