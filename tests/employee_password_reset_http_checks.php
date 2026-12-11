<?php
// Runs against the disposable database and isolated HTTP server created by login_database.php.
$temporaryPassword = 'riverstone';
$personalPassword = 'Personal-Password-593!';
$secondPersonalPassword = 'Additional-Password-681!';
$target = query("SELECT u.user_id,u.auth_version,u.password_hash FROM users u WHERE u.username='department_head'")->fetch();
$superadmin = query("SELECT user_id,password_hash FROM users WHERE username='superadmin'")->fetch();
$studentBefore = query('SELECT password_hash FROM users WHERE user_id=?', [$studentUserId])->fetchColumn();
$targetCookies = [];
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies);
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'user'=>'department_head', 'password'=>$password,
]);
expect_login($response['location'] === '/department_head/departHead_dashboard.php', 'Employee establishes a session before administrator reset');

$adminCookies = [];
$response = student_http($httpBase, '/employee/employee_login.php', $adminCookies);
$response = student_http($httpBase, '/employee/employee_login.php', $adminCookies, [
    'csrf'=>$response['csrf'], 'user'=>'superadmin', 'password'=>$password,
]);
expect_login($response['location'] === '/superadmin/admin.php', 'Super Admin authenticates for employee password reset');
$response = student_http($httpBase, '/superadmin/management.php?section=users', $adminCookies);
expect_login(str_contains($response['status'], '200') && substr_count($response['body'], 'class="btn_reset_password js_reset_password"') === 6,
    'Reset Password buttons render for eligible employees but not Super Admin');
expect_login(str_contains($response['body'], 'id="resetPasswordModal"') && str_contains($response['body'], 'name="confirm_password"'),
    'Reset Password modal renders identity and confirmation controls');
expect_login(str_contains($response['body'], 'Temporary password must contain at least 8 characters. The employee will be required to change it upon login.'),
    'Reset modal renders the temporary-password helper text');
$resetCsrf = $response['csrf'];

$createdMismatch = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$resetCsrf, 'action'=>'save_user', 'section'=>'users', 'email'=>'created-mismatch@example.test',
    'username'=>'created-mismatch', 'employee_number'=>'CREATED-MISMATCH', 'first_name'=>'Created', 'last_name'=>'Mismatch',
    'role'=>'department_head', 'password'=>'riverstone', 'confirm_password'=>'riverstones', 'department_id'=>$departmentId,
]);
$createdMismatchPage = student_http($httpBase, $createdMismatch['location'], $adminCookies);
expect_login(str_contains($createdMismatchPage['body'], 'Temporary passwords do not match')
    && !query("SELECT 1 FROM users WHERE username='created-mismatch'")->fetchColumn(),
    'New employee account rejects mismatched temporary password confirmation');

$created = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$resetCsrf, 'action'=>'save_user', 'section'=>'users', 'email'=>'created-employee@example.test',
    'username'=>'created-employee', 'employee_number'=>'CREATED-EMPLOYEE', 'first_name'=>'Created', 'last_name'=>'Employee',
    'role'=>'department_head', 'password'=>'riverstone', 'confirm_password'=>'riverstone', 'department_id'=>$departmentId,
]);
$createdAccount = query("SELECT user_id,password_hash,must_change_password FROM users WHERE username='created-employee'")->fetch();
expect_login($created['location'] === '/superadmin/management.php?section=users' && $createdAccount
    && password_verify('riverstone', $createdAccount['password_hash']) && (int)$createdAccount['must_change_password'] === 1,
    'Super Admin creates an employee with a lowercase-only temporary password, secure hash, and forced change');

$weakAdmin = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$resetCsrf, 'action'=>'save_user', 'section'=>'users', 'email'=>'weak-admin@example.test',
    'username'=>'weak-admin', 'employee_number'=>'WEAK-ADMIN', 'first_name'=>'Weak', 'last_name'=>'Admin',
    'role'=>'superadmin', 'password'=>'riverstone', 'confirm_password'=>'riverstone', 'department_id'=>$departmentId,
]);
$weakAdminPage = student_http($httpBase, $weakAdmin['location'], $adminCookies);
expect_login(str_contains($weakAdminPage['body'], '12-72 characters')
    && !query("SELECT 1 FROM users WHERE username='weak-admin'")->fetchColumn(),
    'Super Admin account creation keeps the existing strict password policy');

$missingCsrf = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'action'=>'reset_employee_password', 'section'=>'users', 'user_id'=>$target['user_id'],
    'password'=>$temporaryPassword, 'confirm_password'=>$temporaryPassword,
]);
expect_login(str_contains($missingCsrf['status'], '419') && query('SELECT password_hash FROM users WHERE user_id=?', [$target['user_id']])->fetchColumn() === $target['password_hash'],
    'Employee reset rejects a missing CSRF token without changing the password');

foreach ([
    ['short7', 'short7', 'at least 8 characters'],
    ['Password123', 'Password123', 'less common'],
    ['riverstone', 'riverstones', 'do not match'],
] as [$invalidPassword, $invalidConfirmation, $message]) {
    $invalid = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
        'csrf'=>$resetCsrf, 'action'=>'reset_employee_password', 'section'=>'users',
        'user_id'=>$target['user_id'], 'password'=>$invalidPassword, 'confirm_password'=>$invalidConfirmation,
    ]);
    $invalidPage = student_http($httpBase, $invalid['location'], $adminCookies);
    expect_login(str_contains($invalidPage['body'], $message)
        && query('SELECT password_hash FROM users WHERE user_id=?', [$target['user_id']])->fetchColumn() === $target['password_hash'],
        'Invalid temporary password rejected: ' . $message);
}

$response = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$resetCsrf, 'action'=>'reset_employee_password', 'section'=>'users',
    'user_id'=>$target['user_id'], 'password'=>$temporaryPassword, 'confirm_password'=>$temporaryPassword,
]);
expect_login($response['location'] === '/superadmin/management.php?section=users', 'Super Admin reset request returns to User Management');
$successResponse = student_http($httpBase, $response['location'], $adminCookies);
expect_login(str_contains($successResponse['body'], 'Employee password reset. Existing sessions were signed out'),
    'User Management displays a successful reset message');
$afterReset = query('SELECT password_hash,must_change_password,auth_version FROM users WHERE user_id=?', [$target['user_id']])->fetch();
expect_login($afterReset['password_hash'] !== $target['password_hash'] && password_verify($temporaryPassword, $afterReset['password_hash']),
    'Temporary password is persisted as a new secure hash');
expect_login((int)$afterReset['must_change_password'] === 1 && (int)$afterReset['auth_version'] === (int)$target['auth_version'] + 1,
    'Reset requires password change and increments account session version');
$resetAudit = query("SELECT details FROM audit_logs WHERE action='employee_password_reset' AND actor_user_id=? AND entity_id=? ORDER BY audit_id DESC LIMIT 1",
    [$superadmin['user_id'],$target['user_id']])->fetch();
expect_login($resetAudit !== false && (!is_string($resetAudit['details']) || !str_contains($resetAudit['details'], $temporaryPassword)),
    'Employee reset is audited without storing the temporary password');
$response = student_http($httpBase, '/department_head/departHead_dashboard.php', $targetCookies);
expect_login($response['location'] === '/employee/employee_login.php', 'Administrator reset invalidates an existing employee session');
expect_login(employee_login('department_head', $password) === null && employee_login('department_head', $temporaryPassword) !== null,
    'Old password is rejected and temporary password authenticates');

$targetCookies = [];
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies);
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'user'=>'department_head', 'password'=>$temporaryPassword,
]);
expect_login($response['location'] === '/employee/employee_changepass.php', 'Temporary-password login redirects directly to Change Password');
$response = student_http($httpBase, $response['location'], $targetCookies);
expect_login(str_contains($response['body'], 'Your administrator has issued a temporary password. Please create a new password to secure your account.')
    && !str_contains($response['body'], 'name="currentpass"') && str_contains($response['body'], 'name="newpass"')
    && str_contains($response['body'], 'name="confirmnewpass"') && str_contains($response['body'], 'autofocus'),
    'Restricted page omits Current Password, shows one warning, and autofocuses New Password');
$blockedDashboard = student_http($httpBase, '/department_head/departHead_dashboard.php', $targetCookies);
expect_login($blockedDashboard['location'] === '/employee/employee_changepass.php', 'Direct employee dashboard access remains blocked while a password change is required');
$restrictedSessionId = $targetCookies['EVSUPETITION'] ?? '';
expect_login($restrictedSessionId !== '' && expire_temporary_password_session($restrictedSessionId, $temporaryDirectory, $temporaryPassword),
    'Restricted session contains no plaintext temporary password and can expire');
$expiredPage = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies);
expect_login($expiredPage['location'] === '/employee/employee_login.php', 'Expired restricted session requires employee login again');

$targetCookies = [];
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies);
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'user'=>'department_head', 'password'=>$temporaryPassword,
]);
expect_login($response['location'] === '/employee/employee_changepass.php', 'Temporary password creates a fresh restricted session after reauthentication');
$response = student_http($httpBase, $response['location'], $targetCookies);
$cancelForm = 'action="' . e(url('/logout.php')) . '"';
expect_login(str_contains($response['body'], $cancelForm) && str_contains($response['body'], 'class="backer cancel_button"'),
    'Forced-flow Cancel is rendered as a CSRF-protected logout form');
$cancelled = student_http($httpBase, '/logout.php', $targetCookies, ['csrf'=>$response['csrf']]);
$afterCancelDashboard = student_http($httpBase, '/department_head/departHead_dashboard.php', $targetCookies);
expect_login($cancelled['location'] === '/employee/employee_login.php' && $afterCancelDashboard['location'] === '/employee/employee_login.php',
    'Forced-flow Cancel uses secure logout and does not allow dashboard access');

$targetCookies = [];
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies);
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'user'=>'department_head', 'password'=>$temporaryPassword,
]);
$response = student_http($httpBase, $response['location'], $targetCookies);
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'newpass'=>'alllowercasepassword', 'confirmnewpass'=>'differentpassword',
]);
expect_login(str_contains($response['body'], 'matching confirmation'), 'Permanent password confirmation mismatch is rejected');
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'newpass'=>'alllowercasepassword', 'confirmnewpass'=>'alllowercasepassword',
]);
expect_login(str_contains($response['body'], 'uppercase, lowercase, a number, and a special character'), 'Permanent employee password policy remains strict');
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'newpass'=>$temporaryPassword, 'confirmnewpass'=>$temporaryPassword,
]);
expect_login(str_contains($response['body'], 'must be different'), 'Employee cannot reuse the administrator-issued temporary password');
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'newpass'=>$personalPassword, 'confirmnewpass'=>$personalPassword,
]);
expect_login($response['location'] === '/department_head/departHead_dashboard.php', 'Successful password change redirects to the authorized dashboard');
$afterChange = query('SELECT password_hash,must_change_password FROM users WHERE user_id=?', [$target['user_id']])->fetch();
expect_login(password_verify($personalPassword, $afterChange['password_hash']) && !password_verify($temporaryPassword, $afterChange['password_hash']) && (int)$afterChange['must_change_password'] === 0,
    'Personal password replaces temporary password and clears forced-change state');
expect_login(employee_login('department_head', $temporaryPassword) === null,
    'Previous temporary password is rejected after successful update');
$response = student_http($httpBase, '/department_head/departHead_dashboard.php', $targetCookies);
expect_login(str_contains($response['status'], '200'), 'Employee accesses authorized dashboard after changing password');

query('DELETE FROM auth_rate_limits');
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies);
expect_login(str_contains($response['body'], 'name="currentpass"') && !str_contains($response['body'], 'Your administrator has issued a temporary password.'),
    'Voluntary password change retains the Current Password field');
$beforeUnauthorizedChange = query('SELECT password_hash FROM users WHERE user_id=?', [$target['user_id']])->fetchColumn();
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'newpass'=>$secondPersonalPassword, 'confirmnewpass'=>$secondPersonalPassword,
]);
expect_login(str_contains($response['body'], 'Check your current password')
    && query('SELECT password_hash FROM users WHERE user_id=?', [$target['user_id']])->fetchColumn() === $beforeUnauthorizedChange,
    'Voluntary change rejects request without current-password verification');
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'currentpass'=>$personalPassword, 'newpass'=>$secondPersonalPassword, 'confirmnewpass'=>$secondPersonalPassword,
]);
expect_login($response['location'] === '/department_head/departHead_dashboard.php', 'Voluntary change succeeds with verified current password');

$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies);
$other = query("SELECT user_id,password_hash FROM users WHERE username='faculty'")->fetch();
$denied = student_http($httpBase, '/superadmin/management_action.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'action'=>'reset_employee_password', 'section'=>'users',
    'user_id'=>$other['user_id'], 'password'=>$temporaryPassword, 'confirm_password'=>$temporaryPassword,
]);
expect_login(str_contains($denied['status'], '403') && query('SELECT password_hash FROM users WHERE user_id=?', [$other['user_id']])->fetchColumn() === $other['password_hash'],
    'Non-Super-Admin employee cannot reset another employee password');

$response = student_http($httpBase, '/superadmin/management.php?section=users', $adminCookies);
$response = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$response['csrf'], 'action'=>'reset_employee_password', 'section'=>'users',
    'user_id'=>$superadmin['user_id'], 'password'=>$temporaryPassword, 'confirm_password'=>$temporaryPassword,
]);
expect_login(query('SELECT password_hash FROM users WHERE user_id=?', [$superadmin['user_id']])->fetchColumn() === $superadmin['password_hash'],
    'Employee reset endpoint cannot target a Super Admin');
$response = student_http($httpBase, '/superadmin/management.php?section=users', $adminCookies);
$response = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$response['csrf'], 'action'=>'reset_employee_password', 'section'=>'users',
    'user_id'=>$studentUserId, 'password'=>$temporaryPassword, 'confirm_password'=>$temporaryPassword,
]);
expect_login(query('SELECT password_hash FROM users WHERE user_id=?', [$studentUserId])->fetchColumn() === $studentBefore,
    'Employee reset endpoint cannot target a Student');

$accounting = query("SELECT user_id,is_active FROM users WHERE username='accounting'")->fetch();
$response = student_http($httpBase, '/superadmin/management.php?section=users', $adminCookies);
$response = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$response['csrf'], 'action'=>'toggle_user', 'section'=>'users', 'user_id'=>$accounting['user_id'],
]);
$toggled = query('SELECT is_active FROM users WHERE user_id=?', [$accounting['user_id']])->fetchColumn();
expect_login((int)$toggled !== (int)$accounting['is_active'], 'Existing Activate/Deactivate action still works');
$response = student_http($httpBase, '/superadmin/management.php?section=users', $adminCookies);
student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'csrf'=>$response['csrf'], 'action'=>'toggle_user', 'section'=>'users', 'user_id'=>$accounting['user_id'],
]);
