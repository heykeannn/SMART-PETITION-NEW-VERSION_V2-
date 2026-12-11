<?php
require_once __DIR__ . '/bootstrap.php';
if ($signedIn = current_user()) redirect(DASHBOARDS[$signedIn['role']]);
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $account = employee_login(post('user'), $password);
    if ($account) {
        login_user($account);
        redirect((int)($account['must_change_password'] ?? 0) === 1
            ? '/employee/employee_changepass.php'
            : DASHBOARDS[$account['role']]);
    }
    $error = 'Unable to sign in. Check your credentials or try again later.';
}
