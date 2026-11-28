<?php
// Included only by the disposable-database login test runner; never uses live accounts.
require_once dirname(__DIR__) . '/app/student_password_reset.php';
$resetBefore = query('SELECT * FROM users ORDER BY user_id')->fetchAll();
$resetOtpCount = query('SELECT COUNT(*) FROM student_otps')->fetchColumn();
db()->exec(file_get_contents(dirname(__DIR__) . '/assets/database/migrations/006b_student_password_recovery.sql'));
expect_login($resetBefore === query('SELECT * FROM users ORDER BY user_id')->fetchAll()
    && $resetOtpCount === query('SELECT COUNT(*) FROM student_otps')->fetchColumn(), 'Reset migration preserves accounts and OTP rows');

function reset_code(string $messageFile): string {
    if (!preg_match('/Your password reset code is: (\d{6})/', file_get_contents($messageFile), $matches)) throw new RuntimeException('Reset email missing');
    return $matches[1];
}
function fresh_reset(string $messageFile): string {
    query('DELETE FROM auth_rate_limits');
    $_SESSION = [];
    begin_student_password_reset('new@example.test');
    return reset_code($messageFile);
}
$resetPassword = 'UpdatedStudent123!';
$_SESSION = [];
rejects_student(fn()=>complete_student_password_reset($resetPassword, $resetPassword), 'Reset cannot bypass email verification');
$code = fresh_reset($messageFile);
$challenge = $_SESSION['student_reset']['challenge'];
$row = query('SELECT * FROM student_otps WHERE challenge_id=?', [$challenge])->fetch();
expect_login($row['purpose'] === 'password_reset' && password_verify(hash_hmac('sha256', $code, app_key()), $row['otp_hash']), 'Reset OTP delivered through existing SMTP and securely hashed');
expect_login(abs(strtotime($row['expires_at']) - time() - 300) < 10, 'Reset OTP uses five-minute expiry');
rejects_student(fn()=>begin_student_password_reset('new@example.test'), 'Reset resend cooldown enforced');
$_SESSION['student_reset'] = ['challenge'=>$challenge, 'email'=>'new@example.test', 'sent_at'=>time()];
expect_login(verify_otp($challenge, $code) === null, 'Reset OTP cannot be used for login');
expect_login(!verify_student_password_reset('000000'), 'Invalid reset OTP rejected');
query('UPDATE student_otps SET expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE challenge_id=?', [$challenge]);
expect_login(!verify_student_password_reset($code), 'Expired reset OTP rejected');
$code = fresh_reset($messageFile);
for ($i=0; $i<5; $i++) expect_login(!verify_student_password_reset('000000'), 'Reset failed attempt ' . ($i+1));
expect_login(!verify_student_password_reset($code), 'Reset blocked after five failed OTP attempts');
$code = fresh_reset($messageFile);
$oldChallenge = $_SESSION['student_reset']['challenge'];
query('DELETE FROM auth_rate_limits');
begin_student_password_reset('new@example.test');
expect_login(verify_otp($oldChallenge, $code, 'password_reset') === null, 'Resend revokes previous reset code');
$code = reset_code($messageFile);
$previousSessionId = session_id();
expect_login(verify_student_password_reset($code), 'Correct reset OTP verifies');
expect_login(session_id() !== $previousSessionId, 'Reset verification rotates session ID');
expect_login(!verify_student_password_reset($code), 'Verified reset OTP cannot be reused');
rejects_student(fn()=>complete_student_password_reset($resetPassword, 'DifferentPassword123!'), 'Password confirmation mismatch rejected');
rejects_student(fn()=>complete_student_password_reset('weak', 'weak'), 'Reset reuses password strength validation');
$grant = $_SESSION['student_reset'];
$_SESSION['student_reset']['verified_until'] = time()-1;
rejects_student(fn()=>complete_student_password_reset($resetPassword, $resetPassword), 'Expired reset session rejected');
$_SESSION['student_reset'] = $grant;
query('UPDATE student_otps SET consumed_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 16 MINUTE) WHERE challenge_id=?', [$grant['challenge']]);
rejects_student(fn()=>complete_student_password_reset($resetPassword, $resetPassword), 'Database also enforces reset grant expiration');
query('UPDATE student_otps SET consumed_at=UTC_TIMESTAMP() WHERE challenge_id=?', [$grant['challenge']]);
$beforeResetUser = query('SELECT * FROM users WHERE user_id=?', [$newUser['user_id']])->fetch();
$resetStudentId = query('SELECT student_id FROM students WHERE user_id=?', [$newUser['user_id']])->fetchColumn();
$employeesBefore = query("SELECT * FROM users WHERE role<>'student' ORDER BY user_id")->fetchAll();
complete_student_password_reset($resetPassword, $resetPassword);
$afterResetUser = query('SELECT * FROM users WHERE user_id=?', [$newUser['user_id']])->fetch();
expect_login(password_verify($resetPassword, $afterResetUser['password_hash']) && $afterResetUser['password_hash'] !== $resetPassword, 'Reset updates correct student with secure password hash');
expect_login((int)$afterResetUser['auth_version'] === (int)$beforeResetUser['auth_version']+1, 'Reset invalidates other sessions');
expect_login(!query('SELECT 1 FROM student_otps WHERE student_id=? AND revoked_at IS NULL', [$resetStudentId])->fetchColumn(), 'Reset revokes all student OTP grants');
expect_login(array_keys($_SESSION) === ['csrf'], 'Reset clears authentication and recovery session state');
expect_login($employeesBefore === query("SELECT * FROM users WHERE role<>'student' ORDER BY user_id")->fetchAll(), 'Reset leaves all employee accounts unchanged');
expect_login(student_login('NEW-001', $resetPassword)['user_id'] === $newUser['user_id'] && student_login('NEW-001', $newPassword) === null, 'Student logs in with reset password and old password fails');
$_SESSION['student_reset'] = $grant;
rejects_student(fn()=>complete_student_password_reset($resetPassword, $resetPassword), 'Completed reset grant cannot be replayed');
$_SESSION = ['user_id'=>$newUser['user_id'], 'auth_version'=>$beforeResetUser['auth_version'], 'last_seen'=>time()];
expect_login(current_user() === null, 'Old authenticated session is rejected after reset');

// Unknown, employee and inactive addresses take the same generic challenge path.
foreach (['missing@example.test', 'superadmin@example.test'] as $email) {
    query('DELETE FROM auth_rate_limits');
    $beforeCount = query('SELECT COUNT(*) FROM student_otps')->fetchColumn();
    $mailBefore = hash_file('sha256', $messageFile);
    begin_student_password_reset($email);
    expect_login(isset($_SESSION['student_reset']['challenge']) && $beforeCount === query('SELECT COUNT(*) FROM student_otps')->fetchColumn()
        && $mailBefore === hash_file('sha256', $messageFile), 'Generic recovery response without mail or account changes: ' . $email);
}
query('UPDATE users SET is_active=0 WHERE user_id=?', [$newUser['user_id']]);
query('DELETE FROM auth_rate_limits');
begin_student_password_reset('new@example.test');
expect_login(!query('SELECT 1 FROM student_otps WHERE challenge_id=?', [$_SESSION['student_reset']['challenge']])->fetchColumn(), 'Inactive student cannot request reset');
query('UPDATE users SET is_active=1 WHERE user_id=?', [$newUser['user_id']]);
$code = fresh_reset($messageFile);
expect_login(verify_student_password_reset($code), 'Second reset verifies');
query('UPDATE users SET auth_version=auth_version+1 WHERE user_id=?', [$newUser['user_id']]);
rejects_student(fn()=>complete_student_password_reset($resetPassword, $resetPassword), 'Concurrent password/account version change invalidates grant');
$code = fresh_reset($messageFile);
expect_login(verify_student_password_reset($code), 'Resend-after-verification fixture ready');
$grant = $_SESSION['student_reset'];
query('DELETE FROM auth_rate_limits');
begin_student_password_reset('new@example.test');
$_SESSION['student_reset'] = $grant;
rejects_student(fn()=>complete_student_password_reset($resetPassword, $resetPassword), 'New reset request invalidates a previously verified grant');
query('DELETE FROM auth_rate_limits');
for ($i=0; $i<5; $i++) rate_limit('otp-email-hour', 'new@example.test', 5, 3600);
rejects_student(fn()=>begin_student_password_reset('new@example.test'), 'Reset uses existing hourly email request limit');
query('DELETE FROM auth_rate_limits');
for ($i=0; $i<20; $i++) rate_limit('otp-ip', $_SERVER['REMOTE_ADDR'], 20, 3600);
rejects_student(fn()=>begin_student_password_reset('new@example.test'), 'Reset uses existing hourly IP request limit');
query('DELETE FROM auth_rate_limits');
$_SESSION = [];
