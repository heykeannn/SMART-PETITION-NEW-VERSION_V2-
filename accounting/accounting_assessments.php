<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'accounting';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/cashier_workflow.php';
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
            if ($action === 'save') save_group_assessment($id,post('weeks'),post('subject_type') === '' ? null : post('subject_type'));
            elseif ($action === 'forward' && cashier_financial_workflow_enabled()) forward_group_assessment($id);
            elseif ($action === 'publish' && !cashier_financial_workflow_enabled()) publish_group_assessment($id);
            else throw new DomainException('Invalid assessment action.');
            flash($action === 'forward' ? 'Assessment forwarded to Cashier for review.' : ($action === 'publish' ? 'Assessment published and PAOS financial fields updated.' : 'Formula-based assessment draft saved.'));
            redirect('/accounting/accounting_assessments.php?id='.$id . ($action === 'publish' ? '&paos=1' : ''));
        } catch (DomainException $exception) { $error=$exception->getMessage(); }
    }
    $draft = query('SELECT * FROM group_assessments WHERE group_id=?',[$id])->fetch();
    $members = eligible_group_members($id);
    $assessmentSchemaReady = assessment_computation_schema_ready();
    $subjectType = null;
    $subjectTypeError = '';
    $classificationSelectable = false;
    try {
        if ($draft && $draft['status'] === 'issued' && $draft['subject_type'] !== null) {
            $subjectType = $draft['subject_type'];
        } else {
            $sourceType = assessment_subject_source_type($selectedGroup);
            $classificationSelectable = $sourceType === null;
            $selection = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'save'
                ? (post('subject_type') ?: null) : ($sourceType === null ? assessment_saved_subject_type($selectedGroup,$draft) : null);
            $subjectType = assessment_subject_classification($selectedGroup,$selection);
        }
    }
    catch (DomainException $exception) { $subjectTypeError = $exception->getMessage(); }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/accounting_assessment.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/accounting_assessment.css') ?>">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Accounting | Fee Assessments</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/paos.css')) ?>">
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
    <script src="<?= e(asset_url('/assets/js/paos.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/accounting_assessment.js')) ?>"></script>
</body>
</html>






