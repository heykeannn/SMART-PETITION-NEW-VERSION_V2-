<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/student_auth.php';
if ($signedIn = current_user()) redirect(DASHBOARDS[$signedIn['role']]);
if (empty($_SESSION['otp_challenge']) || empty($_SESSION['otp_email'])) redirect('/student/student_login.php');
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (post('action') === 'resend') {
        try {
            $purpose = $_SESSION['student_pending']['purpose'] ?? 'login';
            request_otp($_SESSION['otp_email'], $purpose === 'registration' ? 'registration' : 'login');
            if (isset($_SESSION['student_pending'])) {
                $_SESSION['student_pending']['challenge'] = $_SESSION['otp_challenge'];
                unset($_SESSION['student_pending']['verified_until']);
            }
            flash('If your account is eligible, a new code will arrive shortly. Only the newest code can be used.');
            redirect('/student/otpVerify.php');
        } catch (DomainException $exception) { $error = $exception->getMessage(); }
    } else {
        $parts = $_POST['otp'] ?? [];
        $otp = is_array($parts) && count($parts) === 6 && count(array_filter($parts, 'is_string')) === 6 ? implode('', $parts) : '';
        $registration = ($_SESSION['student_pending']['purpose'] ?? '') === 'registration';
        if ($registration && verify_registration_otp($_SESSION['otp_challenge'], $otp)) {
            redirect('/student/student_register.php');
        }
        $account = $registration ? null : verify_otp($_SESSION['otp_challenge'], $otp);
        if ($account) {
            if (($_SESSION['student_pending']['purpose'] ?? '') === 'setup') {
                try { complete_student_password_setup($account); }
                catch (DomainException $exception) { $error = $exception->getMessage(); $account = null; }
            }
        }
        if ($account) {
            $return = ($_SESSION['student_return'] ?? '') === '/student/student_apply.php' ? '/student/student_apply.php' : DASHBOARDS['student'];
            login_user($account); redirect($return);
        }
        if ($error === '') $error = 'Invalid, expired or already used code, or too many attempts. Request a new code when the cooldown ends.';
    }
}
