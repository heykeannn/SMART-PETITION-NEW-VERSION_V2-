<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/paymongo.php';
$paymentId = filter_var($_GET['payment_id'] ?? '', FILTER_VALIDATE_INT);
try {
    $result = $paymentId ? paymongo_reconcile_checkout((int) $paymentId, (int) $accountProfile['student_id']) : ['status' => 'not_found'];
    flash(match ($result['status'] ?? '') {
        'paid' => 'Payment is verified in the payment ledger.',
        'expired' => 'The hosted checkout expired. No payment was recorded.',
        'not_found' => 'Payment attempt was not found for this student.',
        'unverified' => 'The provider response did not match this checkout. The payment remains unverified.',
        default => 'Payment verification is pending. The browser return does not mark the assessment paid.',
    });
} catch (Throwable) {
    flash('Payment verification is temporarily unavailable. The payment remains unverified.');
}
redirect('/student/student_payment.php');
