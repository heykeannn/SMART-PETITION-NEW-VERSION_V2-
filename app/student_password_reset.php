<?php
declare(strict_types=1);
require_once __DIR__ . '/student_auth.php';

function begin_student_password_reset(string $email): void {
    unset($_SESSION['student_reset']);
    request_otp(strtolower(trim($email)), 'password_reset');
    $_SESSION['student_reset'] = [
        'challenge' => $_SESSION['otp_challenge'],
        'email' => $_SESSION['otp_email'],
        'sent_at' => $_SESSION['otp_sent_at'],
    ];
}

function verify_student_password_reset(string $otp): bool {
    $pending = $_SESSION['student_reset'] ?? [];
    if (empty($pending['challenge']) || isset($pending['verified_until'])) return false;
    $account = verify_otp($pending['challenge'], $otp, 'password_reset');
    if (!$account) return false;
    session_regenerate_id(true);
    $_SESSION['student_reset']['user_id'] = (int)$account['user_id'];
    $_SESSION['student_reset']['auth_version'] = (int)$account['auth_version'];
    $_SESSION['student_reset']['verified_until'] = time() + 900;
    return true;
}

function complete_student_password_reset(string $password, string $confirm): void {
    $pending = $_SESSION['student_reset'] ?? [];
    if (empty($pending['user_id']) || ($pending['verified_until'] ?? 0) <= time()) {
        throw new DomainException('Verify your email again before resetting your password.');
    }
    if ($password !== $confirm) throw new DomainException('New password and confirmation must match.');
    student_password($password);
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $account = query("SELECT u.*, s.student_id FROM users u JOIN students s ON s.user_id=u.user_id WHERE u.user_id=? AND u.role='student' AND s.is_deleted=0 FOR UPDATE", [$pending['user_id']])->fetch();
        $otp = query("SELECT * FROM student_otps WHERE challenge_id=? AND purpose='password_reset' FOR UPDATE", [$pending['challenge']])->fetch();
        if (!$account || !$account['is_active'] || $account['email'] !== $pending['email']
            || (int)$account['auth_version'] !== $pending['auth_version']
            || !$otp || (int)$otp['student_id'] !== (int)$account['student_id']
            || $otp['email'] !== $pending['email'] || !$otp['consumed_at'] || $otp['revoked_at']
            || strtotime($otp['consumed_at']) + 900 <= time()) {
            throw new DomainException('This reset has expired or was already used. Request a new code.');
        }
        query("UPDATE users SET password_hash=?, auth_version=auth_version+1, must_change_password=0 WHERE user_id=? AND role='student'", [$hash, $account['user_id']]);
        query('UPDATE student_otps SET revoked_at=UTC_TIMESTAMP() WHERE student_id=? AND revoked_at IS NULL', [$account['student_id']]);
        audit('student_password_reset', (int)$account['user_id']);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
    // Clear authentication/recovery state and require a fresh password login.
    $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    session_regenerate_id(true);
}
