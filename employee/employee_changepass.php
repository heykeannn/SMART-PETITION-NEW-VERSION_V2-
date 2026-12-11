<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = array_values(array_diff(array_keys(DASHBOARDS), ['student']));
require dirname(__DIR__) . '/app/page.php';
require dirname(__DIR__) . '/app/change_password.php';
$cashierSettingsPage = ($user['role'] ?? '') === 'cashier' && !$restrictedPasswordChange;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_changepass.css')) ?>">
    <title><?= $cashierSettingsPage ? 'Cashier Account Settings | EVSU' : 'Change Password | Smart Petitioned Subject Management System' ?></title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <?php if ($cashierSettingsPage): ?>
    <link rel="stylesheet" href="<?= e(url('/assets/css/accounting_dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>">
    <?php if ($cashierSettingsPage): ?><link rel="stylesheet" href="<?= e(url('/assets/css/cashier_ui.css')) ?>"><?php endif; ?>
    <script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <script defer src="<?= e(url('/assets/js/showlabel.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body class="<?= $restrictedPasswordChange ? 'temporary_password_change' : ($cashierSettingsPage ? 'cashier_settings_page' : '') ?>">

    <div class="main">
        <?php if ($cashierSettingsPage): ?>
        <div class="main2"><?php require dirname(__DIR__) . '/cashier/components/cashier_header.php'; ?></div>
        <div class="main_content">
            <?php require dirname(__DIR__) . '/cashier/components/cashier_sidebar.php'; ?>
            <main class="content cashier_content">
        <?php endif; ?>
        <div class="forgotpass">
            <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo">
            <h2>Change Password</h2>
            <?php if ($restrictedPasswordChange): ?>
            <p class="password_change_notice">Your administrator has issued a temporary password. Please create a new password to secure your account.</p>
            <?php elseif ((int)($user['must_change_password'] ?? 0) === 1): ?>
            <p class="password_change_notice">You must set a new password before you can access the system.</p>
            <?php else: ?>
            <p>Update your password to keep your account secure</p>
            <?php endif; ?>
            <div class="inputers"><?php messages($error); ?>
                <form action="employee_changepass.php" method="post">
<?= csrf_field() ?>
                    <?php if (!$restrictedPasswordChange): ?>
                    <div class="password_field">
                        <div class="input_wrapper">
                            <input type="password" name="currentpass" id="currentpass" placeholder="Current Password" autocomplete="current-password" onfocus="window.showLegend?.('currentpass', 'legend1')" required>
                            <label id="legend1" for="currentpass">Current Password</label>
                            <img class="toggle_password1" src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="Toggle password" onclick="togglePassword1()">
                        </div>
                        <p><small id="currentError" class="error_message"></small></p>
                    </div>
                    <?php endif; ?>
                    <div class="password_field2">
                        <div class="input_wrapper">
                            <input type="password" name="newpass" id="newpass" placeholder="New Password" autocomplete="new-password" onfocus="window.showLegend?.('newpass', 'legend2')" <?= $restrictedPasswordChange ? 'autofocus' : '' ?> required>
                            <label id="legend2" for="newpass">New Password</label>
                            <img class="toggle_password2" src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="Toggle password" onclick="togglePassword2()">
                        </div>
                        <p><small id="newError" class="error_message"></small></p>
                    </div>
                    <div class="password_requirements">
                        <p>Password must contain:</p>
                        <ul>
                            <li id="length" class="invalid">✓ 12+ characters</li>
                            <li id="uppercase" class="invalid">✓ One uppercase</li>
                            <li id="lowercase" class="invalid">✓ One lowercase</li>
                            <li id="number" class="invalid">✓ One number</li>
                            <li id="special" class="invalid">✓ One special character</li>
                        </ul>
                        <div class="strength_container">
                            <div class="strength_bar">
                                <div id="strengthBar"></div>
                            </div>
                            <span id="strengthText">Password strength</span>
                        </div>                        
                    </div>
                    <div class="password_field3">
                        <div class="input_wrapper">
                            <input type="password" name="confirmnewpass" id="confirmnewpass" placeholder="Confirm New Password" autocomplete="new-password" onfocus="window.showLegend?.('confirmnewpass', 'legend3')" required>
                            <label id="legend3" for="confirmnewpass">Confirm New Password</label>
                            <img class="toggle_password3" src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="Toggle password" onclick="togglePassword3()">
                        </div>
                        <p><small id="confirmError" class="error_message"></small></p>
                    </div>
                    <div class="clicker">
                        <button type="submit">Change Password</button>
                    </div>
                </form>
                <?php if ($restrictedPasswordChange): ?>
                    <form class="clicker" method="post" action="<?= e(url('/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="backer cancel_button">Cancel</button>
                    </form>
                <?php else: ?>
                    <div class="clicker">
                        <button type="button" class="backer" onclick="employeePage()">Cancel</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($cashierSettingsPage): ?>
            </main>
        </div>
        <?php endif; ?>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <?php if ($cashierSettingsPage): ?><script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script><?php endif; ?>
    <script src="<?= e(url('/assets/js/showpass.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/password_validation.js')) ?>"></script>
    
</body>
</html>
