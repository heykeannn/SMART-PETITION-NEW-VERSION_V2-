<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
$pageRole = array_values(array_diff(array_keys(DASHBOARDS), ['student','superadmin']));
require __DIR__ . '/app/page.php';
require_once __DIR__ . '/app/petitions.php';
require_once __DIR__ . '/app/paos.php';
require_once __DIR__ . '/app/paos_view.php';

$error = '';
$actorStep = workflow_step_for_role($user['role']);
if ($actorStep === null) { http_response_code(403); exit('This account has no approval workflow stage.'); }
$scriptPath = $_SERVER['SCRIPT_NAME'] ?? '/workflow.php';
$workflowBase = str_starts_with($scriptPath, '/') ? rtrim(str_replace('\\', '/', dirname($scriptPath)), '/') : base_path();
$workflowPath = static fn(string $path): string => $workflowBase . '/' . ltrim($path, '/');
$workflowAsset = static function (string $path) use ($workflowPath): string {
    $absolute = __DIR__ . '/' . ltrim($path, '/');
    $version = is_file($absolute) ? (int)filemtime($absolute) : 0;
    return $workflowPath($path) . ($version ? '?v=' . $version : '');
};

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $groupId = filter_var(post('group_id'), FILTER_VALIDATE_INT);
        $decision = post('decision');
        if (!$groupId) throw new DomainException('Invalid petition group.');
        process_group_approval(
            (int)$groupId,
            $user['role'],
            $actorStep,
            $decision,
            post('remarks'),
            (int)$accountProfile['employee_id'],
            $user['role'] === 'department_head' ? (int)$accountProfile['department_id'] : null
        );
        flash('Petition decision recorded successfully.');
        $returnQuery = '?paos=1&paos_group=' . (int)$groupId;
        if (in_array($user['role'],['campus_director','vpaa','university_president'],true)) $returnQuery .= '&group_id=' . (int)$groupId;
        header('Location: ' . $workflowPath('/workflow.php') . $returnQuery, true, 303);
        exit;
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}

$scopedRole = $user['role'] === 'department_head';
$departmentFilter = $scopedRole ? ' AND s.department_id=?' : '';
$params = [$actorStep, $user['role']];
if ($scopedRole) $params[] = (int)$accountProfile['department_id'];
$isExecutive = in_array($actorStep, [4, 5], true);
$identity = academic_identity_sql('s', 'v', 'g');
$statusFilter = $isExecutive ? '' : " AND g.status IN ('pending','under_review','approved','awaiting_payment')";
$stageFilter = $isExecutive
    ? "(pa.status IS NOT NULL OR (g.status='under_review' AND pa.status IS NULL AND COALESCE((SELECT MAX(sequence_no) FROM petition_approvals x WHERE x.group_id=g.group_id AND x.status='approved'),0)=?))"
    : "COALESCE((SELECT MAX(sequence_no) FROM petition_approvals x WHERE x.group_id=g.group_id AND x.status='approved'),0)=?";
$groups = query(
     "SELECT g.group_id, g.reference_no, g.status, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name,
            d.department_name, t.academic_year, t.semester,
            COUNT(DISTINCT p.petition_id) AS petition_count,
            pa.status AS current_approval_status
     FROM petition_groups g
     JOIN subjects s ON s.subject_id=g.subject_id
      {$identity['join']}
     JOIN departments d ON d.department_id=s.department_id
     JOIN semesters t ON t.semester_id=g.semester_id
     JOIN petitions p ON p.group_id=g.group_id
     LEFT JOIN petition_approvals pa ON pa.group_id=g.group_id AND pa.sequence_no=? AND pa.approval_role=?
     WHERE 1=1 {$statusFilter}
       {$departmentFilter}
     GROUP BY g.group_id, g.reference_no, g.status, {$identity['code']}, {$identity['title']},
              d.department_name, t.academic_year, t.semester, pa.status
      HAVING {$stageFilter}
     ORDER BY g.created_at ASC",
    array_merge($params, [$actorStep - 1])
)->fetchAll();
if ($isExecutive) {
    $requestedGroupId = filter_var($_GET['group_id'] ?? null, FILTER_VALIDATE_INT);
    $groups = array_values(array_filter($groups, static function (array $group) use ($actorStep, $requestedGroupId): bool {
        if ($requestedGroupId && (int)$group['group_id'] !== $requestedGroupId) return false;
        if ($group['current_approval_status'] !== null) return true;
        return approved_workflow_prefix((int)$group['group_id'], $actorStep - 1)
            && group_fully_paid((int)$group['group_id']);
    }));
}
$roleNames = [
    'department_head' => 'Department Head', 'accounting' => 'Accounting',
    'campus_director' => 'Campus Director', 'vpaa' => 'VPAA',
    'university_president' => 'University President',
];
$dashboardStyles = [
    'department_head' => '/assets/css/department_dashboard.css',
    'accounting' => '/assets/css/accounting_dashboard.css',
    'campus_director' => '/assets/css/campusdirector_dashboard.css',
    'vpaa' => '/assets/css/vicepresident_dashboard.css',
    'university_president' => '/assets/css/president_dashboard.css',
];
$sidebarLinks = [
    'department_head' => [
        ['Petition Groups', '/department_head/departHead_petition_groups.php'],
        ['Instructors', '/department_head/departHead_instructors.php'],
        ['Subjects', '/department_head/departHead_subjects.php'],
        ['Students', '/department_head/departHead_students.php'],
        ['Reports', '/department_head/departHead_reports.php'],
    ],
    'accounting' => [
        ['Instructor Rates', '/accounting/accounting_dashboard.php#instructor-rates'],
        ['Assessments', '/accounting/accounting_assessments.php'],
        ['Payment Verification', '/accounting/accounting_payment.php'],
    ],
];
$roleName = $roleNames[$user['role']];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="app-base" content="<?= e($workflowBase) ?>">
<title><?= e($roleName) ?> Approval Queue | EVSU</title>
<link rel="shortcut icon" href="<?= e($workflowPath('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
<link rel="stylesheet" href="<?= e($workflowAsset($dashboardStyles[$user['role']])) ?>">
<link rel="stylesheet" href="<?= e($workflowAsset('/assets/css/auth.css')) ?>">
<link rel="stylesheet" href="<?= e($workflowAsset('/assets/css/employee_layout.css')) ?>">
<link rel="stylesheet" href="<?= e($workflowAsset('/assets/css/workflow.css')) ?>">
<link rel="stylesheet" href="<?= e($workflowAsset('/assets/css/approval_remarks.css')) ?>">
<link rel="stylesheet" href="<?= e($workflowAsset('/assets/css/paos.css')) ?>">
</head>
<body>
<div class="main">
<div class="main2"><header>
    <div class="brand"><img src="<?= e($workflowPath('/assets/icons/evsu_logo.png')) ?>" alt="EVSU logo"><p>Smart Petitioned Subject Management System</p></div>
    <div class="student_profile" id="profileButton">
        <div class="notification" id="notificationButton">
            <i class="fa-solid fa-bell" aria-hidden="true"></i>
            <span class="notification_badge" id="notificationBadge" <?= $unreadNotificationCount ? '' : 'hidden' ?>><?= (int)$unreadNotificationCount ?></span>
            <div class="notification_dropdown" id="notificationDropdown">
                <div class="notification_header"><strong>Notifications</strong><button type="button" id="markAllRead">Mark all as read</button></div>
                <?= render_notification_items($notifications) ?>
            </div>
        </div>
        <div class="student_container"><p><?= e($displayName) ?></p><span class="dropdown_arrow" aria-hidden="true">&#9662;</span></div>
        <div class="profile_dropdown" id="profileDropdown">
            <div class="profile_info"><p><?= e($user['email']) ?></p><span><?= e($roleName) ?></span></div>
            <div class="profile_divider"></div>
            <form class="logout_form" method="post" action="<?= e($workflowPath('/logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
        </div>
    </div>
</header></div>
<div class="main_content">
    <aside class="sidebar">
        <div class="sidebar_header"><h3><?= e(strtoupper($roleName)) ?></h3></div>
        <nav class="sidebar_nav" aria-label="Employee navigation">
            <a class="workflow_nav_link" href="<?= e($workflowPath(DASHBOARDS[$user['role']])) ?>">Dashboard</a>
            <?php foreach ($sidebarLinks[$user['role']] ?? [] as [$label, $path]): ?>
                <a class="workflow_nav_link" href="<?= e($workflowPath($path)) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <a class="workflow_nav_link is_active" href="<?= e($workflowPath('/workflow.php')) ?>" aria-current="page">Approval Queue</a>
        </nav>
    </aside>
    <main class="content">
        <div class="workflow_container">
            <a class="back_link" href="<?= e($workflowPath(DASHBOARDS[$user['role']])) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Dashboard</a>
            <div class="studentwelcome"><h3><?= e($roleName) ?> Approval Queue</h3><p>Review petition requests requiring your approval or action.</p></div>
            <?php messages($error); ?>
            <?php
            $noticeGroupId = filter_var($_GET['paos_group'] ?? '',FILTER_VALIDATE_INT) ?: 0;
            if ($noticeGroupId && ($noticeDocument = paos_document((int)$noticeGroupId)) && paos_can_view($user,(int)$noticeGroupId)) {
                echo paos_render_notice($noticeDocument,$user,($_GET['paos'] ?? '') === '1'
                    ? 'PAOS document updated after your action'
                    : 'PAOS document for this petition group');
            }
            ?>
            <?php if (!$groups): ?><div class="review_card"><div class="review_card_body workflow_empty">No petition groups are currently available for your approval.</div></div><?php endif; ?>
            <?php foreach ($groups as $group): ?>
                <?php
                    $stage = current_workflow_step((int)$group['group_id']);
                    $stageRole = workflow_role_for_step($stage);
                    $stageName = $stageRole === null ? 'Final Approval Complete' : ($roleNames[$stageRole] ?? ucwords(str_replace('_', ' ', $stageRole)));
                    if (in_array($group['status'], ['rejected', 'cancelled'], true)) $stageName = ucwords($group['status']);
                    $statusName = ucwords(str_replace('_', ' ', $group['status']));
                    $statusColor = in_array($group['status'], ['approved', 'completed'], true) ? 'green' : (in_array($group['status'], ['rejected', 'cancelled'], true) ? 'red' : 'yellow');
                ?>
                <section class="review_card" aria-labelledby="group-<?= (int)$group['group_id'] ?>">
                    <div class="review_card_header">
                        <div><p class="workflow_eyebrow">PETITION GROUP</p><h4 id="group-<?= (int)$group['group_id'] ?>"><?= e($group['subject_code']) ?> - <?= e($group['subject_name']) ?></h4></div>
                        <span class="status_badge <?= e($statusColor) ?>"><span class="badge_dot"></span><?= e($statusName) ?></span>
                    </div>
                    <div class="review_card_body">
                        <div class="info_grid">
                            <div class="info_item"><small>Reference</small><strong><?= e($group['reference_no']) ?></strong></div>
                            <div class="info_item"><small>Subject Code</small><strong><?= e($group['subject_code']) ?></strong></div>
                            <div class="info_item"><small>Subject Description</small><strong><?= e($group['subject_name']) ?></strong></div>
                            <div class="info_item"><small>Department</small><strong><?= e($group['department_name']) ?></strong></div>
                            <div class="info_item"><small>Petitioners</small><strong><?= (int)$group['petition_count'] ?></strong></div>
                            <div class="info_item"><small>Current Approval Stage</small><strong><?= e($stageName) ?></strong></div>
                            <div class="info_item"><small>Current Status</small><strong><?= e($statusName) ?></strong></div>
                        </div>
                        <div class="workflow_stage"><i class="fa-solid fa-list-check" aria-hidden="true"></i> Your approval stage: <?= (int)$actorStep ?> of <?= count(PETITION_WORKFLOW) ?> - <?= e($roleName) ?></div>
                        <?php $groupPaos = paos_available() ? paos_document((int)$group['group_id']) : null; ?>
                        <?php if ($groupPaos && paos_can_view($user,(int)$group['group_id'])): ?>
                            <div class="paos_card">
                                <div class="paos_card_head"><div><p class="paos_eyebrow">PAOS DOCUMENT</p><h3>Review the latest available version</h3></div><?= paos_render_status_badge($groupPaos) ?></div>
                                <div class="paos_card_body">
                                    <dl class="paos_meta">
                                        <div><dt>Control number</dt><dd><?= e($groupPaos['control_no'] ?: 'Pending assignment') ?></dd></div>
                                        <div><dt>Current version</dt><dd><?= (int)$groupPaos['current_version'] > 0 ? 'Version ' . (int)$groupPaos['current_version'] : 'Not generated' ?></dd></div>
                                        <div><dt>Document status</dt><dd><?= e(paos_status_label((string)$groupPaos['status'])) ?></dd></div>
                                    </dl>
                                    <?= paos_render_actions($groupPaos,$user,true) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ($group['current_approval_status'] !== null): ?>
                            <p class="workflow_decision">Your decision: <span class="status_badge <?= $group['current_approval_status'] === 'approved' ? 'green' : 'red' ?>"><span class="badge_dot"></span><?= e(ucwords($group['current_approval_status'])) ?></span></p>
                        <?php else: ?>
                            <form class="workflow_form" data-approval-form method="post" action="<?= e($workflowPath('/workflow.php')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="group_id" value="<?= (int)$group['group_id'] ?>">
                                <div class="approval_suggestions" role="group" aria-label="Suggested Remarks">
                                    <span class="approval_suggestions_label">Suggested Remarks</span>
                                    <div class="approval_suggestions_chips">
                                        <?php foreach (PETITION_APPROVAL_SUGGESTIONS as $suggestion): ?>
                                            <button type="button" class="approval_suggestion" data-approval-suggestion="<?= e($suggestion) ?>" aria-pressed="false"><?= e($suggestion) ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <label class="field_label" for="remarks-<?= (int)$group['group_id'] ?>">Remarks</label>
                                <textarea id="remarks-<?= (int)$group['group_id'] ?>" name="remarks" data-approval-remarks rows="4" maxlength="4000" placeholder="Enter your evaluation or reason for rejection..."></textarea>
                                <p class="approval_remarks_help">Remarks are optional for approval but required for rejection.</p>
                                <div class="decision_buttons">
                                    <button type="submit" name="decision" value="approved" class="btn_approve"><i class="fa-solid fa-check" aria-hidden="true"></i> Approve</button>
                                    <button type="submit" name="decision" value="rejected" class="btn_reject"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Reject</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </main>
</div>
</div>
<script src="<?= e($workflowAsset('/assets/js/student_dropdown.js')) ?>"></script>
<script src="<?= e($workflowAsset('/assets/js/approval_remarks.js')) ?>"></script>
<script src="<?= e($workflowAsset('/assets/js/paos.js')) ?>"></script>
</body>
</html>
