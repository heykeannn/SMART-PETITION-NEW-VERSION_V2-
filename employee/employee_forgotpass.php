<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employeeforgotpass.css')) ?>">
    <title>Forgot Password Employee | Smart Petitioned Subject Management System</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>

    <div class="main">
        <div class="forgotpass">
            <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo">
            <h2>Forgot Password</h2>
            <p>Contact your system administrator to reset your employee password.</p>
            <div class="inputers">
                
                <div class="clicker">
                    <button type="button" class="backer" onclick="employeePage()">Back to login</button>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    
</body>
</html>