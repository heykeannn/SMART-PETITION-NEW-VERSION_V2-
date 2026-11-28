<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'accounting';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
$groupId = filter_var($_GET['group_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$student_list = payment_obligations($groupId);
foreach ($student_list as &$student) {
    $paid = money_cents($student['paid_amount']); $due = money_cents($student['amount']);
    $student['balance'] = cents_decimal(max(0,$due-$paid));
    $student['status'] = $paid >= $due && $paid > 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid');
    $student['or_number'] = query("SELECT receipt_reference FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL ORDER BY payment_id DESC LIMIT 1",[$student['assessment_id']])->fetchColumn();
}
unset($student);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/accounting_payment.css')) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Accounting | Payment Verification</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
<link rel="stylesheet" href="<?= e(url('/assets/css/accounting_workflow.css')) ?>">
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
            <aside class="sidebar">
                <div class="sidebar_header">
                    <h3>ACCOUNTING</h3>
                </div>
                <nav class="sidebar_nav">
                    <button type="button" onclick="accountingDashboard()">Dashboard</button>
                    <button type="button" onclick="accountingInstructorRates()">Instructor Rates</button>
                    <button onclick="accountingAssessments()">Assessments</button>
                    <button type="button" class="dashboard">Payment Verification</button>
                    <button type="button" onclick="paosDocuments()">PAOS Documents</button>
                </nav>
            </aside>
            <main class="content">
                <div class="studentwelcome">
                    <h3>Payment Verification</h3>
                    <p>Record verified official receipts against individual student assessments</p>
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
                                    <th>Student ID</th><th>Petition / Subject</th><th>Assessed</th><th>Paid</th><th>Balance</th>
                                    <th>Status</th>
                                    <th class="text_right">Record OR</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($student_list)): ?>
                                    <?php foreach ($student_list as $student): ?>
                                        <tr>
                                            <td class="student_name"><?php echo htmlspecialchars($student['name'] ?? ''); ?></td>
                                            <td class="student_id"><?php echo htmlspecialchars($student['student_number'] ?? ''); ?></td><td><?= e($student['reference_no'].' / '.$student['subject_code']) ?></td>
<td><?= e('₱' . number_format((float)$student['amount'], 2, '.', ',')) ?></td><td><?= e('₱' . number_format((float)$student['paid_amount'], 2, '.', ',')) ?></td><td><?= e('₱' . number_format((float)$student['balance'], 2, '.', ',')) ?></td>
                                            <td>
                                                <?php if (strtolower($student['status']) === 'paid'): ?>
                                                    <span class="badge_paid">Paid · OR <?php echo htmlspecialchars($student['or_number']); ?></span>
                                                <?php else: ?>
                                                    <span class="badge_unpaid"><?= $student['status'] === 'partially_paid' ? 'Partially Paid' : 'Unpaid' ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text_right">
                                                <?php if (strtolower($student['status']) === 'paid'): ?>
                                                    <span class="text_verified">Verified</span>
                                                <?php else: ?>
                                                    <form method="POST" action="process_payment.php" class="or_form">
<?= csrf_field() ?>
                                                        <input type="hidden" name="assessment_id" value="<?= (int)$student['assessment_id'] ?>"><input type="hidden" name="amount" value="<?= e($student['balance']) ?>" class="amount_raw"><input type="text" inputmode="decimal" class="or_amount_display" value="<?= e(number_format((float)$student['balance'], 2, '.', ',')) ?>" data-max="<?= e($student['balance']) ?>" aria-label="Verified payment amount" required>
                                                        <input type="text" name="or_number" placeholder="OR number" class="or_input" required>
                                                        <button type="submit" class="btn_verify">Verify</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="empty_row">
                                        <td colspan="8">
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

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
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
