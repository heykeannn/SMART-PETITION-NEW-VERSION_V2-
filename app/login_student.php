<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/student_auth.php';
if ($signedIn = current_user()) redirect(DASHBOARDS[$signedIn['role']]);
$error = '';
$mode = $_GET['mode'] ?? 'login';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') $mode = post('action');
if (!is_string($mode) || !in_array($mode, ['login', 'signup', 'otp', 'setup'], true)) $mode = 'login';
$requireEvsuEmail = $mode === 'signup' && require_evsu_email();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if ($mode === 'login') {
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $account = student_login(post('student_number'), $password);
            if (!$account) throw new DomainException('Invalid Student ID Number or password, or account unavailable.');
            $return = ($_SESSION['student_return'] ?? '') === '/student/student_apply.php' ? '/student/student_apply.php' : DASHBOARDS['student'];
            login_user($account); redirect($return);
        }
        if (in_array($mode, ['signup', 'setup'], true)) {
            begin_student_registration(strtolower(post('evsuemail')), post('student_number'), is_string($_POST['password'] ?? null) ? $_POST['password'] : '', $mode === 'setup');
        } else {
            unset($_SESSION['student_pending']);
            request_otp(strtolower(post('evsuemail')));
        }
        flash($mode === 'signup' ? 'A verification code has been requested. Check your inbox and spam folder.' : 'If this is an active registered student email, a code will arrive shortly. Check your inbox and spam folder.');
        redirect('/student/otpVerify.php');
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}
