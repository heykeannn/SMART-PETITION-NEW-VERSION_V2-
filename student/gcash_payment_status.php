<?php
declare(strict_types=1);
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
$studentId = (int)$accountProfile['student_id'];
$paymentId = filter_var($_GET['payment_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$payment = $paymentId ? query("SELECT pay.payment_id,pay.amount,pay.currency,pay.provider,pay.provider_transaction_id,
        pay.receipt_path,pay.status,pay.created_at,pay.verified_at,pay.rejection_reason,
        a.amount AS assessed_amount,p.reference_no,s.subject_code,s.subject_name,
        st.first_name,st.last_name,st.student_number
    FROM payments pay
    JOIN fee_assessments a ON a.assessment_id=pay.assessment_id
    JOIN petitions p ON p.petition_id=a.petition_id
    JOIN subjects s ON s.subject_id=p.subject_id
    JOIN students st ON st.student_id=p.student_id
    WHERE pay.payment_id=? AND st.student_id=? AND pay.provider='gcash'", [$paymentId, $studentId])->fetch() : false;
if (!$payment) {
    http_response_code(404);
    exit('Payment submission not found.');
}
$pending = in_array($payment['status'], ['pending', 'processing'], true);
$statusLabel = $pending ? 'Pending Verification' : ucfirst((string)$payment['status']);
?>
<!doctype html>
<html lang="en">
<head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>GCash Payment Status | EVSU</title>
<link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
<style>
main{max-width:720px;margin:30px auto;padding:28px;background:#fff;border:1px solid #ddd;color:#222}
.warning{background:#fff2c9;border:2px solid #9b1b17;padding:14px;text-align:center;font-weight:bold}
.row{padding:10px 0;border-bottom:1px solid #ddd}
.row b{display:inline-block;min-width:190px}
.status{display:inline-block;padding:4px 10px;border-radius:999px;background:#fff7e6;color:#9a5b00;font-weight:700;font-size:13px}
.status.is_verified{background:#edf7ee;color:#1f5d2a}
.actions{margin-top:18px;display:flex;gap:10px;flex-wrap:wrap}
.actions a,.actions button{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:8px 16px;border:1px solid #8b1210;border-radius:8px;background:#fff;color:#8b1210;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
@media print{.actions{display:none}}
</style>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>
<main>
<?php if ($pending): ?>
<p class="warning">PENDING VERIFICATION — This is not yet a confirmed payment. Your balance changes only after the Cashier verifies it.</p>
<?php else: ?>
<p class="warning">Payment record status: <?= e($statusLabel) ?>. This is not a replacement for the official university receipt.</p>
<?php endif; ?>
<h1>Eastern Visayas State University</h1>
<h2>GCash Payment Submission</h2>
<div class="row"><b>Status</b><span class="status<?= $pending ? '' : ' is_verified' ?>"><?= e($statusLabel) ?></span></div>
<div class="row"><b>Student</b><?= e(trim($payment['first_name'] . ' ' . $payment['last_name']) . ' (' . $payment['student_number'] . ')') ?></div>
<div class="row"><b>Petition reference</b><?= e($payment['reference_no']) ?></div>
<div class="row"><b>Subject</b><?= e($payment['subject_code'] . ' — ' . $payment['subject_name']) ?></div>
<div class="row"><b>Assessed amount</b>PHP <?= e(number_format((float)$payment['assessed_amount'], 2, '.', ',')) ?></div>
<div class="row"><b>Submitted amount</b>PHP <?= e(number_format((float)$payment['amount'], 2, '.', ',')) ?></div>
<div class="row"><b>GCash reference</b><?= e($payment['provider_transaction_id'] ?: '—') ?></div>
<div class="row"><b>Submitted at</b><?= e(app_display_datetime((string)$payment['created_at'])) ?></div>
<div class="row"><b>Verified at</b><?= e(app_display_datetime($payment['verified_at'] ? (string)$payment['verified_at'] : null)) ?></div>
<?php if ($payment['status'] === 'failed' && $payment['rejection_reason']): ?><div class="row"><b>Cashier rejection reason</b><?= e($payment['rejection_reason']) ?></div><?php endif; ?>
<div class="actions">
<?php if (!empty($payment['receipt_path'])): ?><a href="<?= e(url('/student/gcash_receipt_view.php?payment_id=' . (int)$payment['payment_id'])) ?>" target="_blank" rel="noopener">View Submitted Receipt</a><?php endif; ?>
<a href="<?= e(url('/student/student_payment.php')) ?>">Back to Payment Assessment</a>
</div>
</main>
</body>
</html>
