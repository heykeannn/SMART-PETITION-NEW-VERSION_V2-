<?php
// Runs against the disposable database and isolated HTTP server created by login_database.php.
$temporaryPassword = 'Temporary-Reset-482!';
$personalPassword = 'Personal-Password-593!';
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
$resetCsrf = $response['csrf'];
$missingCsrf = student_http($httpBase, '/superadmin/management_action.php', $adminCookies, [
    'action'=>'reset_employee_password', 'section'=>'users', 'user_id'=>$target['user_id'],
    'password'=>$temporaryPassword, 'confirm_password'=>$temporaryPassword,
]);
expect_login(str_contains($missingCsrf['status'], '419') && query('SELECT password_hash FROM users WHERE user_id=?', [$target['user_id']])->fetchColumn() === $target['password_hash'],
    'Employee reset rejects a missing CSRF token without changing the password');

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
expect_login((bool)query("SELECT 1 FROM audit_logs WHERE action='employee_password_reset' AND actor_user_id=? AND entity_id=?", [$superadmin['user_id'],$target['user_id']])->fetchColumn(),
    'Employee reset is recorded in the audit log without password data');
$response = student_http($httpBase, '/department_head/departHead_dashboard.php', $targetCookies);
expect_login($response['location'] === '/employee/employee_login.php', 'Administrator reset invalidates an existing employee session');
expect_login(employee_login('department_head', $password) === null && employee_login('department_head', $temporaryPassword) !== null,
    'Old password is rejected and temporary password authenticates');

$targetCookies = [];
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies);
$response = student_http($httpBase, '/employee/employee_login.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'user'=>'department_head', 'password'=>$temporaryPassword,
]);
$response = student_http($httpBase, $response['location'], $targetCookies);
expect_login($response['location'] === '/employee/employee_changepass.php', 'Temporary-password login is forced to Change Password');
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies);
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'currentpass'=>$temporaryPassword, 'newpass'=>$temporaryPassword, 'confirmnewpass'=>$temporaryPassword,
]);
expect_login(str_contains($response['body'], 'must be different'), 'Employee cannot reuse the administrator-issued temporary password');
$response = student_http($httpBase, '/employee/employee_changepass.php', $targetCookies, [
    'csrf'=>$response['csrf'], 'currentpass'=>$temporaryPassword, 'newpass'=>$personalPassword, 'confirmnewpass'=>$personalPassword,
]);
expect_login($response['location'] === '/department_head/departHead_dashboard.php', 'Successful password change redirects to the authorized dashboard');
$afterChange = query('SELECT password_hash,must_change_password FROM users WHERE user_id=?', [$target['user_id']])->fetch();
expect_login(password_verify($personalPassword, $afterChange['password_hash']) && !password_verify($temporaryPassword, $afterChange['password_hash']) && (int)$afterChange['must_change_password'] === 0,
    'Personal password replaces temporary password and clears forced-change state');
$response = student_http($httpBase, '/department_head/departHead_dashboard.php', $targetCookies);
expect_login(str_contains($response['status'], '200'), 'Employee accesses authorized dashboard after changing password');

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
