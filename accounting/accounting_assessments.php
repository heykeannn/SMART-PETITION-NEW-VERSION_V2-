<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'accounting';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/paos.php';
require_once dirname(__DIR__) . '/app/paos_view.php';
$subject_summary = accounting_groups();
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$error = '';
if ($id) {
    try { $selectedGroup = accounting_group($id); }
    catch (DomainException $exception) { http_response_code(404); exit(e($exception->getMessage())); }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        try {
            $action = post('action');
            if ($action === 'save') save_group_assessment($id,post('basis'),post('rate'),post('hours'));
            elseif ($action === 'publish') publish_group_assessment($id);
            else throw new DomainException('Invalid assessment action.');
            flash('Assessment '.($action === 'publish' ? 'published.' : 'draft saved. PAOS financial fields were not updated.'));
            redirect('/accounting/accounting_assessments.php?id='.$id . ($action === 'publish' ? '&paos=1' : ''));
        } catch (DomainException $exception) { $error=$exception->getMessage(); }
    }
    $draft = query('SELECT * FROM group_assessments WHERE group_id=?',[$id])->fetch();
    $members = eligible_group_members($id);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/accounting_assessment.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/accounting_assessment.css') ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Accounting | Fee Assessments</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/paos.css')) ?>">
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
                    <button class="dashboard">Assessments</button>
                    <button type="button" onclick="accountingPayment()">Payment Verification</button>
                    <button type="button" onclick="paosDocuments()">PAOS Documents</button>
                </nav>
            </aside>
            <main class="content">
                <div class="studentwelcome">
                    <h3>Fee Assessments</h3>
                    <p>Endorsed petitions requiring computation and confirmation</p>
                </div>
                <?php
                $paosDocument = $id && paos_available() ? paos_document((int)$id) : null;
                if ($paosDocument): ?>
                    <div class="reports_container"><?= paos_render_notice($paosDocument,$user,($_GET['paos'] ?? '') === '1'
                        ? 'PAOS document updated after Accounting publication'
                        : 'PAOS document for this petition group') ?></div>
                <?php endif; ?>
                <div class="reports_container"><?php require dirname(__DIR__) . ($id ? '/app/accounting_assessment_view.php' : '/app/accounting_table.php'); ?></div>
            </main>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
</body>
</html>






