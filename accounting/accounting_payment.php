<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'accounting';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/group_payment_certification.php';
$groupId = filter_var($_GET['group_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$student_list = payment_obligations($groupId);
$gpcEnabled = env('GPC_ACCOUNTING_APPROVAL_REQUIRED','0') === '1' && gpc_schema_ready();
$gpcByAssessment = [];
foreach ($student_list as &$student) {
    $paid = money_cents($student['paid_amount']); $due = money_cents($student['amount']);
    $student['paid_cents'] = $paid;
    $student['balance'] = cents_decimal(max(0,$due-$paid));
    $student['status'] = $paid >= $due && $paid > 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid');
    $assessmentKey = (int)$student['group_assessment_id'];
    if ($gpcEnabled && !array_key_exists($assessmentKey,$gpcByAssessment)) {
        $certificate = gpc_current_for_assessment($assessmentKey);
        if ($certificate) {
            $evidence = gpc_current_evidence($assessmentKey);
            if (!$evidence['eligible'] || !hash_equals((string)$certificate['snapshot_sha256'],(string)$evidence['snapshot_sha256'])) $certificate = null;
        }
        $gpcByAssessment[$assessmentKey] = $certificate;
    }
    $student['gpc_certification'] = $gpcByAssessment[$assessmentKey] ?? null;
    $student['gpc_member'] = $student['gpc_certification']
        ? query('SELECT obligation_cents,verified_paid_cents FROM group_payment_certification_members WHERE certification_id=? AND assessment_id=?',[(int)$student['gpc_certification']['certification_id'],(int)$student['assessment_id']])->fetch()
        : false;
    $student['payment_records'] = query("SELECT payment_id,amount,receipt_reference,provider,provider_transaction_id,
            receipt_path,rejection_reason,status,verified_at,created_at
        FROM payments WHERE assessment_id=? AND currency='PHP'
          AND ((status='paid' AND verified_at IS NOT NULL) OR provider='gcash')
        ORDER BY created_at,payment_id",[(int)$student['assessment_id']])->fetchAll();
    $student['has_unresolved_paymongo'] = (bool)query("SELECT 1 FROM payments WHERE assessment_id=? AND provider='paymongo_test' AND status IN ('pending','processing') LIMIT 1",[(int)$student['assessment_id']])->fetchColumn();
}
unset($student);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/accounting_payment.css')) ?>">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Accounting | Payment Verification</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
<link rel="stylesheet" href="<?= e(url('/assets/css/accounting_workflow.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>">
    <script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>
    <div class="main">
        <div class="main2">
            <header>
                <div class="brand">
                    <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo">
                    <p>Smart Petitioned Subject Management System</p>
                </div>
                <div class="student_profile" id="profileButton">
                    <div class="notification" id="notificationButton">
                        <i class="fa-solid fa-bell"></i>
                        <span class="notification_badge" id="notificationBadge" hidden>0</span>
                        <div class="notification_dropdown" id="notificationDropdown">
                            <div class="notification_header">
                                <strong>Notifications</strong>
                                <button type="button" id="markAllRead">Mark all as read</button>
                            </div>
                        </div>
                    </div>
                    <div class="student_container">
                        <p><?= e($displayName) ?></p>
                        <span class="dropdown_arrow">⌄</span>
                    </div>
                    <div class="profile_dropdown" id="profileDropdown">
                        <div class="profile_info">
                            <p><?= e($user["email"]) ?></p><span><?= e($profileLabel) ?></span>
                        </div>
                        <div class="profile_divider"></div>
                        <form class="logout_form" method="post" action="<?= e(url("/logout.php")) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
                    </div>
                </div>
            </header>
        </div>
        <div class="main_content">
            <?php require __DIR__ . '/components/accounting_sidebar.php'; ?>
            <main class="content">
                <div class="studentwelcome">
                    <h3>Payment Verification</h3>
                    <p>Confirmed payment records and Cashier petition verification</p>
                </div>
                <div class="payment_card"><?php messages(); ?>
                    <?php if (!empty($subject_info)): ?>
                        <div class="payment_card_header">
                            <div class="subject_info">
                                <h4><?php echo htmlspecialchars($subject_info['code_title'] ?? ''); ?></h4>
                                <span class="ref_number"><?php echo htmlspecialchars($subject_info['reference'] ?? ''); ?></span>
                            </div>
                            <div class="amount_info">
                                <span class="amount_label">PER STUDENT</span>
                                <h3 class="amount_val"><?= e('₱' . number_format((float)($subject_info['per_student'] ?? 0), 2, '.', ',')) ?></h3>
                                <span class="paid_status_badge">
                                    <?php echo htmlspecialchars($subject_info['paid_count'] ?? 0); ?>/<?php echo htmlspecialchars($subject_info['total_count'] ?? 0); ?> paid
                                </span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="table_responsive">
                        <table class="payment_table">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Student ID</th><th>Petition / Subject</th><th class="amount_cell">Required amount</th><th class="amount_cell">Confirmed paid</th><th class="amount_cell">Balance</th>
                                    <th>Payment Method</th>
                                    <th>Status</th>
                                    <th>Payment details / Record payment</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($student_list)): ?>
                                    <?php foreach ($student_list as $student): ?>
                                        <?php
                                        $paymentMethods = [];
                                        $modalPayments = [];
                                        foreach ($student['payment_records'] as $payment) {
                                            $isGcash = $payment['provider'] === 'gcash';
                                            $method = $isGcash ? 'GCash' : ($payment['provider'] === 'manual_or' ? 'Cash' : ucfirst((string)$payment['provider']));
                                            $paymentMethods[$method] = true;
                                            $paymentStatus = $isGcash
                                                ? ($payment['status'] === 'paid' && $payment['verified_at'] ? 'Verified by Cashier' : ($payment['status'] === 'failed' ? 'Rejected by Cashier' : ($payment['status'] === 'pending' || $payment['status'] === 'processing' ? 'Pending Cashier verification' : ucfirst((string)$payment['status']))))
                                                : ($payment['status'] === 'paid' ? 'Recorded' : ucfirst((string)$payment['status']));
                                            $modalPayments[] = [
                                                'method' => $method,
                                                'amount' => number_format((float)$payment['amount'], 2, '.', ','),
                                                'status' => $paymentStatus,
                                                'status_type' => $payment['status'] === 'paid' ? 'paid' : ($payment['status'] === 'failed' ? 'rejected' : 'pending'),
                                                'reference' => $isGcash ? ($payment['provider_transaction_id'] ?: $payment['receipt_reference'] ?: '—') : '',
                                                'or_number' => !$isGcash ? ($payment['receipt_reference'] ?: $payment['provider_transaction_id'] ?: '—') : '',
                                                'receipt_url' => $isGcash && !empty($payment['receipt_path']) ? url('/accounting/gcash_receipt_view.php?payment_id='.(int)$payment['payment_id']) : '',
                                                'rejection_reason' => $payment['status'] === 'failed' ? (string)($payment['rejection_reason'] ?? '') : '',
                                            ];
                                        }
                                        $petitionCertified = $student['gpc_certification'] && $student['gpc_member']
                                            && (int)$student['gpc_member']['verified_paid_cents'] === (int)$student['gpc_member']['obligation_cents'];
                                        $petitionCertificationStatus = $petitionCertified
                                            ? 'Certified by Cashier · '.(string)$student['gpc_certification']['certification_reference'].' · '.(string)$student['gpc_certification']['cashier_name'].' · '.app_display_datetime((string)$student['gpc_certification']['certified_at'])
                                            : ($gpcEnabled ? 'Pending Cashier petition certification' : 'Not applicable');
                                        $paymentDetails = [
                                            'student' => (string)$student['name'],
                                            'student_id' => (string)$student['student_number'],
                                            'petition' => (string)$student['reference_no'],
                                            'subject' => (string)$student['subject_code'],
                                            'required' => number_format((float)$student['amount'], 2, '.', ','),
                                            'confirmed' => number_format((float)$student['paid_amount'], 2, '.', ','),
                                            'balance' => number_format((float)$student['balance'], 2, '.', ','),
                                            'method' => implode(', ', array_keys($paymentMethods)) ?: '—',
                                            'status' => ucfirst(str_replace('_', ' ', (string)$student['status'])),
                                            'petition_certification' => $petitionCertificationStatus,
                                            'payments' => $modalPayments,
                                        ];
                                        ?>
                                        <tr>
                                            <td class="student_name"><?php echo htmlspecialchars($student['name'] ?? ''); ?></td>
                                            <td class="student_id"><?php echo htmlspecialchars($student['student_number'] ?? ''); ?></td><td><?= e($student['reference_no'].' / '.$student['subject_code']) ?></td>
                                            <td class="amount_cell"><?= e('₱' . number_format((float)$student['amount'], 2, '.', ',')) ?></td><td class="amount_cell"><?= e('₱' . number_format((float)$student['paid_amount'], 2, '.', ',')) ?></td><td class="amount_cell"><?= e('₱' . number_format((float)$student['balance'], 2, '.', ',')) ?></td>
                                            <td><div class="payment_method_list"><?php if ($paymentMethods): ?><?php foreach (array_keys($paymentMethods) as $method): ?><span class="payment_method_badge"><?= e($method) ?></span><?php endforeach; ?><?php else: ?>—<?php endif; ?></div></td>
                                            <td>
                                                <?php if ($student['status'] === 'paid'): ?><span class="badge_paid">Paid</span>
                                                <?php elseif ($student['status'] === 'partially_paid'): ?><span class="badge_unpaid">Partially Paid</span>
                                                <?php else: ?><span class="badge_unpaid">Unpaid</span><?php endif; ?>
                                                <?php if ($petitionCertified): ?><small class="petition_certification_status">Petition certification: Certified by Cashier</small>
                                                <?php elseif ($gpcEnabled && $student['status'] === 'paid'): ?><small class="petition_certification_status">Petition certification: Pending Cashier review</small>
                                                <?php elseif ($gpcEnabled && $student['paid_cents'] > 0): ?><small class="petition_certification_status">Petition certification awaits full payment and Cashier review</small><?php endif; ?>
                                            </td>
                                            <td class="payment_details_cell">
                                                <?php if ($student['payment_records']): ?><button type="button" class="accounting_view_details" data-payment-details="<?= e(json_encode($paymentDetails, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_THROW_ON_ERROR)) ?>">View Details</button><?php else: ?>—<?php endif; ?>
                                                <?php if ($student['status'] !== 'paid' && !$student['has_unresolved_paymongo']): ?><form method="post" action="<?= e(url('/accounting/process_payment.php')) ?>" class="or_form"><?= csrf_field() ?><input type="hidden" name="assessment_id" value="<?= (int)$student['assessment_id'] ?>"><input type="hidden" name="group_id" value="<?= (int)$student['group_id'] ?>"><input type="hidden" name="amount" value="<?= e($student['balance']) ?>" class="amount_raw"><input type="text" inputmode="decimal" class="or_amount_display" value="<?= e(number_format((float)$student['balance'],2,'.',',')) ?>" data-max="<?= e($student['balance']) ?>" aria-label="New manual payment amount" required><input type="text" name="or_number" placeholder="New OR number" class="or_input" aria-label="New official receipt number" required><button type="submit" class="btn_verify">Record Payment</button></form>
                                                <?php elseif ($student['has_unresolved_paymongo']): ?><small>Resolve the pending PayMongo checkout before recording a manual payment.</small><?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="empty_row">
                                        <td colspan="9">
                                            <div class="empty_state">
                                                <i class="fa-solid fa-folder-open"></i>
                                                <p>No record found</p>
                                                <span>There are currently no student records available for payment verification.</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <dialog class="accounting_payment_modal" id="accountingPaymentModal" aria-labelledby="accountingPaymentModalTitle">
        <div class="accounting_payment_modal_panel">
            <header class="accounting_payment_modal_header">
                <div><h2 id="accountingPaymentModalTitle">Payment Details</h2><p>Read-only payment and petition information</p></div>
                <button type="button" class="accounting_payment_modal_close" data-close-payment-modal aria-label="Close payment details">&times;</button>
            </header>
            <div class="accounting_payment_modal_body">
                <h3>Assessment</h3><dl class="accounting_payment_summary" id="accountingPaymentSummary"></dl>
                <section class="accounting_petition_certification"><strong>Petition-level certification</strong><span id="accountingPetitionCertification"></span></section>
                <h3>Payment records</h3><div class="accounting_payment_records" id="accountingPaymentRecords"></div>
            </div>
            <footer class="accounting_payment_modal_footer"><button type="button" class="accounting_payment_modal_done" data-close-payment-modal>Close</button></footer>
        </div>
    </dialog>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/accounting_payment_details.js')) ?>"></script>
    <script>
    (function () {
        function normalize(value) { return String(value == null ? '' : value).replace(/,/g, '').trim(); }
        document.querySelectorAll('.or_form').forEach(function (form) {
            var raw = form.querySelector('.amount_raw');
            var display = form.querySelector('.or_amount_display');
            if (!raw || !display) return;
            display.addEventListener('input', function () { raw.value = normalize(display.value); });
            display.addEventListener('blur', function () {
                var n = parseFloat(normalize(display.value));
                if (isFinite(n)) {
                    display.value = n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    raw.value = n.toFixed(2);
                }
            });
            form.addEventListener('submit', function (event) {
                var n = parseFloat(normalize(display.value));
                var max = parseFloat(display.getAttribute('data-max'));
                if (!isFinite(n) || n <= 0) { event.preventDefault(); window.alert('Enter a valid payment amount.'); return; }
                if (isFinite(max) && n > max) { event.preventDefault(); window.alert('Payment exceeds the outstanding balance.'); return; }
                raw.value = n.toFixed(2);
            });
        });
    })();
    </script>
</body>
</html>
