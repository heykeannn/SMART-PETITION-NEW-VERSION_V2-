<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/paymongo.php';
require_once dirname(__DIR__).'/app/group_accounting.php';
$paymentId = filter_var($_GET['payment_id'] ?? '', FILTER_VALIDATE_INT);
$confirmation = $paymentId ? paymongo_payment_confirmation((int) $paymentId, (int) $accountProfile['student_id']) : null;
if (! $confirmation) {
    http_response_code(404);
    exit('Verified payment confirmation not found.');
}
?>
<!doctype html><html lang="en"><head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PayMongo Test Confirmation | EVSU</title><link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>"><style>main{max-width:720px;margin:30px auto;padding:28px;background:#fff;border:1px solid #ddd;color:#222}.notice{background:#fff2c9;border:2px solid #9b1b17;padding:14px;text-align:center;font-weight:bold}.row{padding:10px 0;border-bottom:1px solid #ddd}.row b{display:inline-block;min-width:190px}@media print{button,a{display:none}}</style>    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head><body><main>
<p class="notice">TEST PAYMENT CONFIRMATION — NO REAL FUNDS COLLECTED. NOT AN OFFICIAL UNIVERSITY RECEIPT.</p>
<h1>Eastern Visayas State University</h1><h2>PayMongo GCash Test Confirmation</h2>
<div class="row"><b>Confirmation reference</b><?= e($confirmation['confirmation_reference']) ?></div>
<div class="row"><b>Student</b><?= e(trim($confirmation['first_name'].' '.$confirmation['last_name'])) ?></div>
<div class="row"><b>Petition reference</b><?= e($confirmation['reference_no']) ?></div>
<div class="row"><b>Subject</b><?= e($confirmation['subject_code'].' — '.$confirmation['subject_name']) ?></div>
<div class="row"><b>Amount</b>PHP <?= e(number_format(money_cents((string) $confirmation['amount']) / 100, 2, '.', ',')) ?></div>
<div class="row"><b>Payment method</b>GCash · PayMongo test mode</div>
<div class="row"><b>Provider transaction</b><?= e($confirmation['provider_transaction_id']) ?></div>
<div class="row"><b>Verified at</b><?= e(app_display_datetime((string)$confirmation['paid_at'])) ?></div>
<p>This confirmation reflects a verified synthetic test payment in the provider-neutral ledger. It does not approve a petition or replace the official Cashier receipt.</p>
<button onclick="window.print()">Print</button> <a href="<?= e(url('/student/student_payment.php')) ?>">Back to Payment Assessment</a></main></body></html>
