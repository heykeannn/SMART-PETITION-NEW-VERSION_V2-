<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'cashier'; require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/cashier_preview.php';
require_once dirname(__DIR__) . '/app/gcash_cashier.php';
cashier_preview_require_schema();

$cashierDecisionError = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        $decision = post('action');
        if (!in_array($decision, ['verify_gcash','reject_gcash'], true)) throw new DomainException('Invalid payment review action.');
        $result = cashier_decide_gcash_payment(
            $user,
            (int)(filter_var(post('payment_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0),
            $decision === 'verify_gcash' ? 'verify' : 'reject',
            post('rejection_reason'),
            post('confirm_received') === 'yes'
        );
        flash($result['decision'] === 'verify'
            ? 'GCash payment verified and added to the student’s paid balance.'
            : 'GCash payment rejected. The student can review the reason and submit a new payment.');
        redirect('/cashier/GCash_verification.php');
    } catch (DomainException $error) {
        $cashierDecisionError = $error->getMessage();
    }
}
$gcashPayments = cashier_pending_gcash_payments($user);
?>
<!DOCTYPE html><html lang="en"><head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="app-base" content="<?= e(base_path()) ?>"><title>GCash Verification | EVSU</title>
<link rel="stylesheet" href="<?= e(url('/assets/css/accounting_dashboard.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/cashier_ui.css')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
<script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head><body><div class="main"><div class="main2"><?php require __DIR__ . '/components/cashier_header.php'; ?></div>
<div class="main_content"><?php require __DIR__ . '/components/cashier_sidebar.php'; ?><main class="content cashier_content">
<div class="studentwelcome"><h3>GCash Verification</h3><p>Review submitted GCash payments and confirm transactions received.</p></div>
<?php messages(); ?>
<?php if ($cashierDecisionError !== ''): ?><p class="auth_message" role="alert"><?= e($cashierDecisionError) ?></p><?php endif; ?>
<div class="reports_container"><section class="report_section" aria-labelledby="cashier-gcash-title">
    <h4 id="cashier-gcash-title" class="section_title">GCash Payment Records</h4>
    <div class="table_card_container"><div class="table_responsive"><table class="reports_table"><thead><tr><th>Petition / Subject</th><th>Student</th><th>Required</th><th>Submitted</th><th>GCash Reference</th><th>Receipt</th><th>Status</th><th>Cashier Action</th></tr></thead><tbody>
    <?php foreach ($gcashPayments as $payment): ?><tr>
        <td><strong><?= e($payment['reference_no']) ?></strong><br><?= e($payment['subject_code'].' — '.$payment['subject_name']) ?></td>
        <td><?= e($payment['student_name'].' ('.$payment['student_number'].')') ?></td>
        <td>₱<?= e(number_format((float)$payment['required_amount'],2,'.',',')) ?></td>
        <td>₱<?= e(number_format((float)$payment['amount'],2,'.',',')) ?></td>
        <td><?= e($payment['provider_transaction_id'] ?: $payment['receipt_reference'] ?: '—') ?></td>
        <td><?php if (!empty($payment['receipt_path'])): ?><a href="<?= e(url('/cashier/gcash_receipt_view.php?payment_id='.(int)$payment['payment_id'])) ?>" target="_blank" rel="noopener">View receipt</a><?php else: ?>Missing<?php endif; ?></td>
        <td><span class="cashier_status_badge<?= $payment['status'] === 'paid' ? ' is_issued' : ($payment['status'] === 'failed' ? ' is_rejected' : '') ?>"><?= $payment['status'] === 'paid' ? 'Paid' : ($payment['status'] === 'failed' ? 'Rejected' : 'Pending Verification') ?></span><?php if ($payment['status'] === 'failed' && !empty($payment['rejection_reason'])): ?><small class="cashier_gcash_rejection_reason"><?= e($payment['rejection_reason']) ?></small><?php endif; ?></td>
        <td><?php if ($payment['status'] === 'pending'): ?>
            <form class="cashier_gcash_actions" method="post">
                <?= csrf_field() ?><input type="hidden" name="payment_id" value="<?= (int)$payment['payment_id'] ?>">
                <label><input type="checkbox" name="confirm_received" value="yes" required> I confirmed receipt in GCash.</label>
                <div class="cashier_gcash_action_buttons">
                    <button class="cashier_view_button cashier_gcash_verify_button" type="submit" name="action" value="verify_gcash">Verify Payment</button>
                    <button class="cashier_view_button cashier_gcash_reject_button" type="submit" name="action" value="reject_gcash" formnovalidate>Reject Payment</button>
                </div>
            </form>
        <?php else: ?>—<?php endif; ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$gcashPayments): ?><tr><td class="cashier_empty_state" colspan="8">No GCash payment records are available.</td></tr><?php endif; ?>
    </tbody></table></div></div>
</section></div>
</main></div></div>
<script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
</body></html>
