<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/system_settings.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';
$requireEvsuEmail = require_evsu_email();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/admin_settings.css')) ?>">
    <title>Super Admin Settings - EVSU Petition Portal</title>
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_layout.css')) ?>">
</head>
<body>
<div class="main">
    <div class="main2">
        <header>
            <div class="brand"><img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo"><p>Smart Petitioned Subject Management System</p></div>
            <div class="student_profile" id="profileButton">
                <div class="student_container"><p><?= e($displayName) ?></p><span class="dropdown_arrow">⌄</span></div>
                <div class="profile_dropdown" id="profileDropdown">
                    <div class="profile_info"><p><?= e($user['email']) ?></p><span><?= e($profileLabel) ?></span></div>
                    <div class="profile_divider"></div>
                    <a href="#">My Profile</a>
                    <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
                </div>
            </div>
        </header>
    </div>
    <div class="main_content">
        <aside class="sidebar">
            <div class="sidebar_header"><h3>SUPER ADMIN</h3></div>
            <nav class="sidebar_nav">
                <button type="button" onclick="adminDashboard()">Dashboard</button>
                <button type="button" onclick="adminPmanagement()">Petition Management</button>
                <button type="button" onclick="adminManagement('users')">User Management</button>
                <button type="button" onclick="adminWorkflow()">Workflow Monitoring</button>
                <button type="button" onclick="adminReports()">Reports &amp; Analytics</button>
                <button type="button" onclick="adminLogs()">System Logs</button>
                <button type="button" class="dashboard" aria-current="page">Settings</button>
            </nav>
        </aside>
        <main class="content">
            <div class="admin_welcome"><h3>Settings</h3><p>Manage system-wide registration preferences.</p></div>
            <section class="settings_card" aria-labelledby="registration-settings-title">
                <div class="settings_heading">
                    <div><h2 id="registration-settings-title">Student Registration Settings</h2><p>Configure which email addresses students may use for new accounts.</p></div>
                </div>
                <div class="setting_row">
                    <div class="setting_copy">
                        <label id="email-setting-label" for="requireEvsuEmail"><strong>Require EVSU Email Address</strong></label>
                        <p>When enabled, students must register using an official @evsu.edu.ph email address. When disabled, students may also register using personal email addresses.</p>
                        <p id="settingStatus" class="setting_status <?= $requireEvsuEmail ? 'enabled' : 'disabled' ?>" role="status"><?= $requireEvsuEmail ? 'Enabled: Only official EVSU email addresses are accepted.' : 'Disabled: Official EVSU and personal email addresses are accepted.' ?></p>
                        <p id="saveMessage" class="save_message" aria-live="polite"></p>
                    </div>
                    <label class="toggle" aria-labelledby="email-setting-label">
                        <input id="requireEvsuEmail" type="checkbox" <?= $requireEvsuEmail ? 'checked' : '' ?>>
                        <span class="toggle_track"><span class="toggle_text toggle_on">ON</span><span class="toggle_text toggle_off">OFF</span></span>
                    </label>
                </div>
            </section>
        </main>
    </div>
</div>
<script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
<script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>
<script src="<?= e(url('/assets/js/admin_settings.js')) ?>"></script>
</body>
</html>
