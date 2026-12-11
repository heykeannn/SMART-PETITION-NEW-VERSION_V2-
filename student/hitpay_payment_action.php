<?php
declare(strict_types=1);
$pageRole='student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/hitpay.php';
try {
    $studentId=(int)$accountProfile['student_id'];
    if (post('action')==='start') {
        $assessmentId=filter_var(post('assessment_id'),FILTER_VALIDATE_INT);
        if (!$assessmentId || $assessmentId<1) throw new DomainException('Invalid assessment.');
        $attempt=hitpay_start_checkout($studentId,$assessmentId);
        if (!hitpay_checkout_url_is_valid((string)$attempt['checkout_url'])) throw new DomainException('Hosted checkout is unavailable.');
        header('Location: '.$attempt['checkout_url'],true,303); exit;
    }
    if (post('action')==='check') {
        $attemptId=filter_var(post('attempt_id'),FILTER_VALIDATE_INT);
        $attempt=$attemptId ? query('SELECT * FROM hitpay_payment_attempts WHERE attempt_id=? AND student_id=?',[$attemptId,$studentId])->fetch() : false;
        if (!$attempt) throw new DomainException('Payment attempt not found.');
        if (empty($attempt['provider_request_id'])) throw new DomainException('The provider request is still being reconciled. Contact the Cashier before starting another checkout.');
        hitpay_reconcile_request((string)$attempt['provider_request_id']);
        flash('Payment status checked with HitPay.');
        redirect('/student/student_payment.php');
    }
    throw new DomainException('Unsupported payment action.');
} catch (Throwable $error) {
    flash($error instanceof DomainException ? $error->getMessage() : 'Payment status is temporarily unavailable. Please try again later.');
    redirect('/student/student_payment.php');
}
