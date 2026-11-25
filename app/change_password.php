<?php
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $current = is_string($_POST['currentpass'] ?? null) ? $_POST['currentpass'] : '';
    $new = is_string($_POST['newpass'] ?? null) ? $_POST['newpass'] : '';
    $confirm = is_string($_POST['confirmnewpass'] ?? null) ? $_POST['confirmnewpass'] : '';
    $hash = query('SELECT password_hash FROM users WHERE user_id=?', [$user['user_id']])->fetchColumn();
    if (!rate_limit('password-change', (string)$user['user_id'], 5, 900) || !password_verify($current, $hash)) $error = 'Unable to change password. Check your current password or try again later.';
    elseif (password_verify($new, $hash)) $error = 'Your new password must be different from your temporary or current password.';
    elseif (strlen($new) < 12 || strlen($new) > 72 || $new !== $confirm) $error = 'Use a password of 12–72 characters and matching confirmation.';
    elseif (!preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new) || !preg_match('/[0-9]/', $new) || !preg_match('/[^A-Za-z0-9]/', $new)) $error = 'Password must include uppercase, lowercase, a number, and a special character.';
    else {
        db()->beginTransaction();
        query('UPDATE users SET password_hash=?, auth_version=auth_version+1, must_change_password=0 WHERE user_id=?', [password_hash($new, PASSWORD_DEFAULT), $user['user_id']]);
        audit('password_changed', (int)$user['user_id']); db()->commit();
        $_SESSION['auth_version'] = (int)$user['auth_version'] + 1;
        session_regenerate_id(true); flash('Password changed. Other sessions have been signed out.');
        redirect(DASHBOARDS[$user['role']]);
    }
}
