<?php
declare(strict_types=1);
$pageRole='student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/hitpay.php';
$requestId=trim((string)($_GET['reference']??''));
$attempt=query("SELECT * FROM hitpay_payment_attempts WHERE student_id=? AND provider_request_id=? AND environment='sandbox'",[(int)$accountProfile['student_id'],$requestId])->fetch();
if (!$attempt) { http_response_code(404); exit('Payment request not found.'); }
try {
    $result=hitpay_reconcile_request($requestId,'return_check');
    flash(match($result['status']) {
        'paid'=>'HitPay verified your sandbox payment. This test payment is not credited to official financial records.',
        'failed'=>'HitPay reports that the test payment failed.',
        'expired'=>'This HitPay checkout expired. You may start a new test checkout.',
        'cancelled'=>'The HitPay checkout was cancelled.',
        'reconciliation_required'=>'HitPay confirms a transaction, but the assessment changed. It has been flagged for administrator reconciliation.',
        default=>'Payment is still processing. Check status again shortly.'
    });
} catch(Throwable $error) {
    flash('Payment verification is temporarily unavailable. No payment has been marked successful.');
}
redirect('/student/student_payment.php');
