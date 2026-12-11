<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/student_password_reset.php';
if ($signedIn = current_user()) redirect(DASHBOARDS[$signedIn['role']]);
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        switch (post('action')) {
            case 'request':
                begin_student_password_reset(post('email'));
                flash('If this is an active registered student email, a code will arrive shortly. Check your inbox and spam folder.');
                break;
            case 'resend':
                $email = $_SESSION['student_reset']['email'] ?? '';
                if ($email === '') throw new DomainException('Enter your registered email address first.');
                // Keep the current challenge usable when a resend is rate-limited.
                $previous = $_SESSION['student_reset'];
                try { begin_student_password_reset($email); }
                catch (DomainException $exception) { $_SESSION['student_reset'] = $previous; throw $exception; }
                flash('If your account is eligible, a new code will arrive shortly. Only the newest code can be used.');
                break;
            case 'verify':
                if (!verify_student_password_reset(post('otp'))) throw new DomainException('Invalid, expired or already used code, or too many attempts. Request a new code when the cooldown ends.');
                break;
            case 'reset':
                complete_student_password_reset(
                    is_string($_POST['password'] ?? null) ? $_POST['password'] : '',
                    is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : ''
                );
                flash('Password reset successfully. Sign in with your new password. Other sessions have been signed out.');
                redirect('/student/student_login.php');
            case 'restart':
                unset($_SESSION['student_reset']);
                break;
            default:
                throw new DomainException('Invalid recovery request.');
        }
        redirect('/student/student_forgotpass.php');
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}
$pending = $_SESSION['student_reset'] ?? [];
if (isset($pending['verified_until']) && $pending['verified_until'] <= time()) {
    unset($_SESSION['student_reset']);
    $pending = [];
    $error = 'Your reset session expired. Request a new code.';
}
$stage = isset($pending['verified_until']) ? 'reset' : (isset($pending['challenge']) ? 'verify' : 'request');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/studentlogin.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <title>Student Forgot Password | EVSU Petition Portal</title>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>
<div class="main">
    <div class="login_card">
        <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="EVSU logo">
        <h2><?= $stage === 'reset' ? 'Reset Password' : ($stage === 'verify' ? 'Verify Your Email' : 'Forgot Password') ?></h2>
        <h4>Student Password Recovery</h4>
        <div class="userinput">
            <?php messages($error); ?>
            <form method="post" action="<?= e(url('/student/student_forgotpass.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= e($stage) ?>">
                <?php if ($stage === 'request'): ?>
                    <p class="auth_hint">Enter your registered student email to request a verification code.</p>
                    <label class="auth_field_label" for="email">EVSU Email Address</label>
                    <input type="email" id="email" name="email" autocomplete="email" maxlength="254" value="<?= e(post('email')) ?>" required>
                <?php elseif ($stage === 'verify'): ?>
                    <p class="auth_hint">Enter the six-digit code sent to <?= e($pending['email']) ?>. Codes expire after five minutes and allow up to five attempts.</p>
                    <label class="auth_field_label" for="otp">Verification Code</label>
                    <input type="text" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
                    <p class="auth_hint">Code expires in <span id="otpTimer" data-expires="<?= (int)$pending['sent_at'] + 300 ?>">05:00</span>. Wait at least 60 seconds between requests; hourly limits also apply.</p>
                <?php else: ?>
                    <p class="auth_hint">Use 12–72 characters with uppercase, lowercase, a number, and a special character.</p>
                    <?php foreach (['password' => 'New Password', 'confirm_password' => 'Confirm New Password'] as $name => $label): ?>
                        <label class="auth_field_label" for="<?= e($name) ?>"><?= e($label) ?></label>
                        <div class="student_password">
                            <input type="password" id="<?= e($name) ?>" name="<?= e($name) ?>" autocomplete="new-password" minlength="12" maxlength="72" required>
                            <button class="password_toggle" type="button" aria-controls="<?= e($name) ?>" aria-pressed="false" aria-label="Show password">
                                <img src="<?= e(url('/assets/icons/showpass.png')) ?>" data-show-src="<?= e(url('/assets/icons/showpass.png')) ?>" data-hide-src="<?= e(url('/assets/icons/hidepass.png')) ?>" alt="" aria-hidden="true">
                            </button>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <div class="clicker"><button type="submit"><?= $stage === 'request' ? 'Send OTP' : ($stage === 'verify' ? 'Verify Code' : 'Reset Password') ?></button></div>
            </form>
            <?php if ($stage === 'verify'): ?>
                <form method="post" action="<?= e(url('/student/student_forgotpass.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resend">
                    <div class="clicker"><button type="submit">Resend Code</button></div>
                </form>
            <?php endif; ?>
            <?php if ($stage !== 'request'): ?>
                <form method="post" action="<?= e(url('/student/student_forgotpass.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="restart">
                    <div class="clicker"><button type="submit">Start Again</button></div>
                </form>
            <?php endif; ?>
        </div>
        <div class="backpage"><a href="<?= e(url('/student/student_login.php')) ?>">Back to Student Login</a></div>
    </div>
</div>
<script src="<?= e(url('/assets/js/student_auth.js')) ?>"></script>
<script src="<?= e(url('/assets/js/otp_copypaste.js')) ?>"></script>
</body>
</html>
