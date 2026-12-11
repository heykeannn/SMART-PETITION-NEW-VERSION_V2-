<?php
declare(strict_types=1);
$pageRole='student';
require dirname(__DIR__).'/app/page.php';
$studentId=(int)$accountProfile['student_id'];
$attemptId=filter_var($_GET['attempt']??'',FILTER_VALIDATE_INT);
$paymentId=filter_var($_GET['payment_id']??'',FILTER_VALIDATE_INT);
$mayaSandbox=false;
if ($attemptId) {
    $receipt=query("SELECT h.*,p.reference_no,s.subject_code,s.subject_name,su.first_name,su.last_name FROM hitpay_payment_attempts h
        JOIN petitions p ON p.petition_id=h.petition_id JOIN subjects s ON s.subject_id=p.subject_id JOIN students su ON su.student_id=h.student_id
        WHERE h.attempt_id=? AND h.student_id=? AND h.environment='sandbox' AND h.status='paid'",[$attemptId,$studentId])->fetch();
    if (!$receipt) { http_response_code(404); exit('Test receipt not found.'); }
    $sandbox=true;
} else {
    $receipt=$paymentId ? query("SELECT pay.*,a.amount AS assessed_amount,p.reference_no,s.subject_code,s.subject_name,st.first_name,st.last_name
        FROM payments pay JOIN fee_assessments a ON a.assessment_id=pay.assessment_id JOIN petitions p ON p.petition_id=a.petition_id
        JOIN subjects s ON s.subject_id=p.subject_id JOIN students st ON st.student_id=p.student_id
        WHERE pay.payment_id=? AND st.student_id=? AND pay.status='paid' AND pay.verified_at IS NOT NULL AND pay.paid_at IS NOT NULL",[$paymentId,$studentId])->fetch():false;
    if (!$receipt) { http_response_code(404); exit('Verified payment record not found.'); }
    $sandbox=($receipt['provider']??'')==='maya_sandbox';
    $mayaSandbox=$sandbox;
}
?>
<!doctype html><html lang="en"><head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $sandbox?'Sandbox Test Receipt':'Payment Verification Record' ?> | EVSU</title><link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>"><style>main{max-width:720px;margin:30px auto;padding:28px;background:#fff;border:1px solid #ddd;color:#222}.warning{background:#fff2c9;border:2px solid #9b1b17;padding:14px;text-align:center;font-weight:bold}.row{padding:10px 0;border-bottom:1px solid #ddd}.row b{display:inline-block;min-width:190px}@media print{button,a{display:none}}</style>    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head><body><main>
<?php if($sandbox): ?><p class="warning">SANDBOX — TEST PAYMENT — NOT AN OFFICIAL RECEIPT. NO REAL MONEY WAS COLLECTED.</p><?php else: ?><p class="warning">Payment verification record only. This is not a replacement for the official university receipt issued by the Cashier.</p><?php endif; ?>
<h1>Eastern Visayas State University</h1><h2><?= $mayaSandbox?'Maya Sandbox Test Payment Confirmation':($sandbox?'Sandbox Test Receipt':'Verified Payment Record') ?></h2>
<div class="row"><b>Control / reference</b><?= e($mayaSandbox?($receipt['receipt_reference']?:'MAYA-TEST-'.$receipt['payment_id']):($sandbox?$receipt['receipt_control_number']:($receipt['receipt_reference']?:$receipt['payment_id']))) ?></div><div class="row"><b>Student</b><?= e(trim($receipt['first_name'].' '.$receipt['last_name'])) ?></div><div class="row"><b>Petition reference</b><?= e($receipt['reference_no']) ?></div><div class="row"><b>Subject</b><?= e($receipt['subject_code'].' — '.$receipt['subject_name']) ?></div><div class="row"><b>Assessment</b>PHP <?= e($sandbox?$receipt['amount']:$receipt['assessed_amount']) ?></div><div class="row"><b>Amount paid</b>PHP <?= e($receipt['amount']) ?></div><div class="row"><b>Payment method</b><?= e($mayaSandbox?'Maya Checkout Sandbox':($sandbox?($receipt['payment_method']?:'HitPay hosted checkout'):$receipt['provider'])) ?></div><div class="row"><b>Transaction reference</b><?= e($sandbox?($receipt['provider_transaction_id']?:$receipt['payment_reference']??''):($receipt['provider_transaction_id']?:'')) ?></div><div class="row"><b>Payment date</b><?= e(app_display_datetime((string)($receipt['paid_at']??''))) ?></div><div class="row"><b>Verification</b><?= $mayaSandbox?'Maya transaction retrieved and verified · sandbox only':($sandbox?'HitPay verified · sandbox only':'Verified in the payment ledger') ?></div>
<button onclick="window.print()">Print</button> <a href="<?= e(url('/student/student_payment.php')) ?>">Back to Payment Assessment</a></main></body></html>
