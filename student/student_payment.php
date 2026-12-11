<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';
$includeCancelledAssessments = true;
require dirname(__DIR__) . '/app/student_data.php';
$gcashSettings = gcash_payment_settings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_payment.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_payment.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Payment Assessment - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><meta name="csrf-token" content="<?= e(csrf_token()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_layout.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_layout.css') ?>">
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
                <?php require dirname(__DIR__) . '/app/student_account_menu.php'; ?>
            </header>
        </div>
        <div class="main_content">
            <aside class="sidebar">
                <div class="sidebar_header">
                    <h3>STUDENT</h3>
                </div>
                <nav class="sidebar_nav">
                    <button onclick="studentDashboard()">Dashboard</button>
                    <button onclick="applyPetition()">Apply for Petition</button>
                    <button onclick="myPetition()">My Petition</button>
                    <button class="payment">Payment Assessment</button>
                </nav>
            </aside>
            <main class="content">
                <div class="payment_head">
                    <h3>Payment Assessment</h3>
                    <p>Fees computed and confirmed by the Accounting Office.</p>
                </div>
                <div class="payment_card">
                    <div class="payment_card_header">
                        <div class="header_left">
                            <h4>Assessed Petitions</h4>
                            <p>Issued assessments and verified payment balances</p>
                        </div>
                        <div class="header_right">
                            <span class="outstanding_label">OUTSTANDING</span>
                            <span class="outstanding_amount">₱<?php echo isset($total_outstanding) ? number_format($total_outstanding, 2) : '0.00'; ?></span>
                        </div>
                    </div>
                    <?php if (!$gcashSettings): ?><p class="payment_unavailable" role="status">GCash payment is currently unavailable. The QR image and account number have not been configured.</p><?php endif; ?>
                    <?php messages(); ?>
                    <div class="table_container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Subject</th>
                                    <th>Instructor / Term</th><th>Students Sharing</th><th>Total Compensation</th>
                                    <th>My Share</th>
                                    <th>Status</th>
                                    <th class="text_right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($assessments)): ?>
                                    <?php foreach ($assessments as $row): ?>
                                        <tr>
                                            <td class="ref_code"><?php echo htmlspecialchars($row['reference_no']); ?></td>
                                            <td>
                                                <div class="subject_code"><?php echo htmlspecialchars($row['subject_code']); ?></div>
                                                <div class="subject_name"><?php echo htmlspecialchars($row['subject_title']); ?></div>
                                            </td>
                                            <td><?= e($row['instructor'] ?: 'Not yet assigned') ?><br><?= e($row['academic_year'].' '.$row['semester']) ?></td>
<td><?= $row['student_count'] !== null ? (int)$row['student_count'] : '—' ?></td><td class="fee_text">₱<?php echo number_format($row['total_fee'], 2); ?></td>
                                            <td class="fee_text share_highlight">₱<?php echo number_format($row['my_share'], 2); ?></td>
                                            <td>
                                                <span class="status_badge status_<?php echo strtolower($row['status']); ?>">
                                                    <span class="dot"></span> <?php echo strtoupper(htmlspecialchars(str_replace('_',' ',$row['status']))); ?>
                                                </span>
                                            </td>
                                            <td class="text-right">
                                                <div class="payment_actions">
                                                <?php $s=$row['status']; ?>
                                                <?php if ($s === 'paid' && $row['latest_payment_id']): ?><a href="<?= e(url('/student/payment_receipt.php?payment_id='.(int)$row['latest_payment_id'])) ?>" class="btn_doc"><i class="fa-solid fa-receipt"></i> View Receipt</a>
                                                <?php elseif ($s === 'cancelled'): ?><span class="payment_unavailable_inline">Assessment cancelled</span>
                                                <?php elseif ($s === 'pending_verification' && !empty($row['pending_payment_id'])): ?><a href="<?= e(url('/student/gcash_payment_status.php?payment_id='.(int)$row['pending_payment_id'])) ?>" class="btn_doc"><i class="fa-solid fa-clock"></i> View Payment</a>
                                                <?php elseif (in_array($s,['unpaid','partially_paid','failed','expired','checkout_cancelled','processing'],true)): ?><button type="button" class="btn_pay" data-gcash-assessment-id="<?= (int)$row['id'] ?>">Pay Now</button><?php endif; ?>
                                                <?php if ($s !== 'cancelled'): ?><a href="download_assessment.php?id=<?php echo $row['id']; ?>" class="btn_doc"><i class="fa-solid fa-file-pdf"></i> View Slip</a><?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php elseif (empty($pending_assessments)): ?>
                                    <tr>
                                        <td colspan="8" class="empty_cell">
                                            No assessments issued yet.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php foreach ($pending_assessments as $pending): ?>
<tr><td><?= e($pending['reference_no']) ?><br><small>Group: <?= e($pending['group_reference_no']) ?></small></td><td><?= e($pending['subject_code'].' — '.$pending['subject_title']) ?></td><td><?= e($pending['instructor'] ?: 'Not yet assigned') ?><br><?= e($pending['academic_year'].' '.$pending['semester']) ?></td><td>—</td><td>—</td><td>—</td><td>Pending Assessment</td><td>Not published</td></tr>
<?php endforeach; ?></tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <dialog id="gcashPaymentModal" class="gcash_payment_modal" aria-labelledby="gcashModalTitle">
        <div class="gcash_modal_header">
            <div><span class="gcash_eyebrow">GCASH PAYMENT</span><h2 id="gcashModalTitle">Pay for your petition</h2><p>Use the GCash account and QR image provided by EVSU.</p></div>
            <button id="gcashClose" class="gcash_close" type="button" aria-label="Close payment details">&times;</button>
        </div>
        <p id="gcashModalStatus" class="gcash_modal_status" role="status" aria-live="polite"></p>
        <div class="gcash_modal_grid">
            <section class="gcash_qr_panel" aria-label="GCash QR payment details">
                <div id="gcashQrFrame" class="gcash_qr_frame"><img id="gcashQrImage" alt="Super Admin uploaded GCash QR code" hidden></div>
                <p class="gcash_qr_hint">Scan this QR code with your GCash app.</p>
                <a id="gcashDownloadQr" class="gcash_download" href="#" download="gcash-qr.png" hidden><i class="fa-solid fa-download" aria-hidden="true"></i> Download QR Code</a>
                <div class="gcash_account"><span>GCash account number</span><strong id="gcashAccountNumber">—</strong></div>
            </section>
            <section class="gcash_details_panel" aria-label="Assessment and payment information">
                <div class="gcash_assessment_details"><div><span>Petition reference</span><strong id="gcashPetitionReference">—</strong></div><div><span>Subject</span><strong id="gcashSubject">—</strong></div><div class="gcash_amount"><span>Exact amount to pay</span><strong id="gcashAmount">—</strong></div></div>
                <div class="gcash_receipt_fields">
                    <div id="gcashPaymentForm">
                        <label for="gcashTransactionReference">Transaction Reference Number</label>
                        <input id="gcashTransactionReference" type="text" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="Enter your 13-digit GCash reference number" disabled>
                        <label for="gcashPaymentReceipt">Upload Payment Receipt</label>
                        <input id="gcashPaymentReceipt" type="file" accept="image/png,image/jpeg,application/pdf" disabled>
                        <p>Upload a clear GCash receipt showing the complete reference number.</p>
                        <button id="gcashValidatePayment" class="gcash_validate" type="button" disabled>Validate Receipt</button>
                        <p id="gcashValidationResult" class="gcash_validation" role="status" aria-live="polite" hidden></p>
                    </div>
                    <div id="gcashSuccess" class="gcash_success" hidden>
                        <div class="gcash_success_icon" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
                        <h3>Payment submitted for verification</h3>
                        <p id="gcashSuccessMessage"></p>
                        <p id="gcashSuccessReference" class="gcash_success_reference"></p>
                        <a id="gcashSuccessView" class="btn_pay gcash_success_view" href="#">View Payment</a>
                        <button id="gcashSuccessDone" class="gcash_validate" type="button">Done</button>
                        <p class="gcash_success_note">Your outstanding balance stays unchanged until the Cashier verifies this payment.</p>
                    </div>
                </div>
                <button id="gcashSubmitPayment" class="btn_pay gcash_submit" type="button" disabled>Submit Payment</button>
                <p id="gcashValidationNote" class="gcash_validation_note">Reference matching only validates these details. It does not confirm that money was received.</p>
            </section>
        </div>
    </dialog>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/student_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_sidebar_icons.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/student_gcash.js')) ?>"></script>
    
</body>
</html>
