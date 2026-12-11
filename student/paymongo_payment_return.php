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
        'expired' => 'The PayMongo checkout expired. No payment was recorded.',
        'not_found' => 'Payment attempt was not found for this student.',
        'unverified' => 'Payment is unverified. No ledger payment was recorded.',
        default => 'PayMongo returned to the portal. Payment remains pending until the signed webhook is verified.',
    });
} catch (Throwable) {
    flash('PayMongo returned to the portal. Payment remains unverified until server-side verification succeeds.');
}
redirect('/student/student_payment.php');
