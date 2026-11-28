<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'accounting';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/instructor_rates.php';
$rateError = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (post('action') !== 'save_rate') throw new DomainException('Unknown action.');
        $facultyId = filter_var(post('faculty_id'), FILTER_VALIDATE_INT);
        if (!$facultyId || $facultyId < 1) throw new DomainException('Select a valid instructor.');
        save_instructor_rate($facultyId, post('hourly_rate'));
        flash('Instructor hourly rate saved. Published assessments remain unchanged.');
        redirect('/accounting/accounting_dashboard.php#instructor-rates');
    } catch (DomainException $exception) { $rateError = $exception->getMessage(); }
    catch (Throwable $exception) { error_log('Instructor rate update failed: '.get_class($exception)); $rateError = 'Unable to save the rate. Please try again.'; }
}
$rateSearch = is_string($_GET['instructor_search'] ?? null) ? mb_substr(trim($_GET['instructor_search']),0,100) : '';
$rateInstructors = query("SELECT f.faculty_id,f.hourly_rate,f.academic_rank,e.employee_number,
    CONCAT(e.first_name,' ',e.last_name) AS name,d.department_name
    FROM faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id JOIN users u ON u.user_id=e.user_id
    LEFT JOIN departments d ON d.department_id=e.department_id
    WHERE u.role='faculty' AND (CONCAT(e.first_name,' ',e.last_name) LIKE ? OR e.employee_number LIKE ?)
    ORDER BY e.last_name,e.first_name", ['%'.$rateSearch.'%','%'.$rateSearch.'%'])->fetchAll();
$subject_summary = accounting_groups();
$obligations = payment_obligations();
$forAssessment = count(array_filter($subject_summary, fn($r) => $r['status'] !== 'PUBLISHED'));
$awaitingPayment = 0; $assessedCents = 0; $collectedCents = 0;
foreach ($obligations as $obligation) {
    $assessedCents += money_cents($obligation['amount']);
    $collectedCents += money_cents($obligation['paid_amount']);
    if (money_cents($obligation['paid_amount']) < money_cents($obligation['amount'])) $awaitingPayment++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/accounting_dashboard.css')) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Accounting | Dashboard</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/accounting_workflow.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/skeleton_loading.css')) ?>">
    <script src="<?= e(asset_url('/assets/js/skeleton_loading.js')) ?>"></script>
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
                    <button class="dashboard">Dashboard</button>
                    <button type="button" onclick="document.getElementById('instructor-rates').scrollIntoView()">Instructor Rates</button>
                    <button type="button" onclick="accountingAssessments()">Assessments</button>
                    <button type="button" onclick="accountingPayment()">Payment Verification</button>
                    <button type="button" onclick="paosDocuments()">PAOS Documents</button>
                </nav>
            </aside>
            <main class="content">
                <div class="skeleton_scope" data-skeleton="accounting">
                    <div class="skeleton_overlay skeleton_accounting" aria-hidden="true">
                        <div class="studentwelcome skeleton_welcome">
                            <span class="skel_line skel_w260 skel_h34"></span>
                            <span class="skel_line skel_w320 skel_h14"></span>
                        </div>
                        <div class="reports_container">
                            <div class="report_section">
                                <span class="skel_line skel_w160 skel_h16"></span>
                                <div class="dashboard_cards skeleton_cards">
                                    <?php for ($i = 0; $i < 4; $i++): ?>
                                        <div class="report_card skeleton_card">
                                            <span class="skel_line skel_w110 skel_h12"></span>
                                            <span class="skel_line skel_w140 skel_h30"></span>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="report_section">
                                <span class="skel_line skel_w260 skel_h16"></span>
                                <div class="table_card_container skeleton_table">
                                    <div class="table_toolbar">
                                        <span class="skel_line skel_w280 skel_h38"></span>
                                        <span class="skel_line skel_w160 skel_h38"></span>
                                    </div>
                                    <div class="skeleton_table_body">
                                        <div class="skeleton_table_head">
                                            <?php for ($i = 0; $i < 8; $i++): ?>
                                                <span class="skel_line skel_w70 skel_h11"></span>
                                            <?php endfor; ?>
                                        </div>
                                        <?php for ($row = 0; $row < 5; $row++): ?>
                                            <div class="skeleton_table_row">
                                                <span class="skel_line skel_w80 skel_h12"></span>
                                                <span class="skel_line skel_w120 skel_h12"></span>
                                                <span class="skel_line skel_w100 skel_h12"></span>
                                                <span class="skel_line skel_w40 skel_h12"></span>
                                                <span class="skel_line skel_w70 skel_h12"></span>
                                                <span class="skel_line skel_w80 skel_h12"></span>
                                                <span class="skel_line skel_w70 skel_h22 skel_round"></span>
                                                <span class="skel_line skel_w44 skel_h26"></span>
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                    <div class="table_footer">
                                        <span class="skel_line skel_w160 skel_h12"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="report_section">
                                <span class="skel_line skel_w240 skel_h16"></span>
                                <span class="skel_line skel_w420 skel_h13"></span>
                                <div class="assessment_form">
                                    <span class="skel_line skel_w280 skel_h38"></span>
                                    <span class="skel_line skel_w90 skel_h34"></span>
                                </div>
                                <div class="table_responsive skeleton_table skeleton_table_five skeleton_table_plain" data-skeleton-mirror="#instructor-rates .table_responsive">
                                    <div class="skeleton_table_body">
                                        <div class="skeleton_table_head">
                                            <?php for ($i = 0; $i < 5; $i++): ?>
                                                <span class="skel_line skel_w70 skel_h11"></span>
                                            <?php endfor; ?>
                                        </div>
                                        <?php for ($row = 0; $row < 4; $row++): ?>
                                            <div class="skeleton_table_row">
                                                <span class="skel_line skel_w120 skel_h12"></span>
                                                <span class="skel_line skel_w110 skel_h12"></span>
                                                <span class="skel_line skel_w80 skel_h12"></span>
                                                <span class="skel_line skel_w70 skel_h12"></span>
                                                <span class="skel_line skel_w140 skel_h30"></span>
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="skeleton_content" data-skeleton-content>
                        <div class="studentwelcome">
                            <h3>Accounting Dashboard</h3>
                            <p>Automatic fee computation and payment verification</p>
                        </div>
                        <div class="reports_container">
                            <div class="report_section">
                                <h4 class="section_title">Petition Overview</h4>
                                <div class="dashboard_cards">
                                    <div id="card2" class="report_card">
                                        <span>FOR ASSESSMENT</span>
                                        <h2><?= $forAssessment ?></h2>
                                    </div>
                                    <div id="card3" class="report_card">
                                        <span>AWAITING PAYMENT</span>
                                        <h2><?= $awaitingPayment ?></h2>
                                    </div>
                                    <div id="card4" class="report_card">
                                        <span>TOTAL ASSESSED</span>
                                        <h2><?= e('₱' . number_format((float) cents_decimal($assessedCents), 2, '.', ',')) ?></h2>
                                    </div>
                                    <div id="card5" class="report_card">
                                        <span>TOTAL COLLECTED</span>
                                        <h2><?= e('₱' . number_format((float) cents_decimal($collectedCents), 2, '.', ',')) ?></h2>
                                    </div>
                                </div>
                            </div>
                            <?php require dirname(__DIR__) . '/app/accounting_table.php'; ?>
                            <?php require dirname(__DIR__) . '/app/accounting_instructor_rates_view.php'; ?>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
</body>
</html>
