<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
$pageRole = ['department_head','accounting','superadmin'];
require __DIR__ . '/app/page.php';
require_once __DIR__ . '/app/paos.php';
require_once __DIR__ . '/app/paos_view.php';

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post('action');
    $groupId = filter_var(post('group_id'),FILTER_VALIDATE_INT) ?: 0;
    if ($action === 'paos_retry') {
        if (!$groupId) { $error = 'Invalid petition group.'; }
        else {
            try {
                $document = paos_document((int)$groupId);
                if (!$document || !paos_can_retry($user,$document)) throw new DomainException('You are not authorized to retry this PAOS generation.');
                paos_retry((int)$groupId);
                flash('PAOS generation retried successfully. The approval was not repeated.');
                redirect('/paos_documents.php?group_id=' . (int)$groupId);
            } catch (DomainException $exception) {
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('PAOS retry failed for group ' . $groupId . ': ' . get_class($exception));
                $error = 'PAOS generation failed again. The committed approval was not repeated.';
            }
        }
    } elseif ($action === 'paos_correction' && $user['role'] === 'superadmin') {
        $reason = trim(post('correction_reason'));
        $detail = trim(post('correction_detail'));
        if (!$groupId) { $error = 'Invalid petition group.'; }
        elseif ($reason === '' || mb_strlen($reason) > 255) { $error = 'A correction reason (max 255 chars) is required.'; }
        else {
            try {
                $document = paos_document((int)$groupId);
                if (!$document) throw new DomainException('PAOS document not found.');
                audit('superadmin_paos_correction_requested', (int)$user['user_id'], (int)$document['paos_id'], json_encode([
                    'group_id' => $groupId,
                    'control_no' => $document['control_no'] ?? null,
                    'reason' => $reason,
                    'detail' => $detail,
                ], JSON_THROW_ON_ERROR));
                flash('Correction request recorded in the audit trail. Permanent control number and approval history were preserved.');
                redirect('/paos_documents.php?group_id=' . (int)$groupId);
            } catch (DomainException $exception) {
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('PAOS correction request failed: ' . get_class($exception));
                $error = 'Unable to record the correction request.';
            }
        }
    } else {
        $error = 'Invalid PAOS action.';
    }
}

$search = is_string($_GET['control_no'] ?? null) ? strtoupper(trim($_GET['control_no'])) : '';
$searchError = '';
if ($search !== '' && !preg_match('/^EVSU-PAOS-[0-9]{4}-[0-9]{6}$/D',$search)) {
    $searchError = 'Enter the complete PAOS control number in the format EVSU-PAOS-YYYY-NNNNNN.';
}
$verification = $search !== '' && $searchError === '' ? paos_verify_control($search) : null;
$selectedGroupId = filter_var($_GET['group_id'] ?? '',FILTER_VALIDATE_INT) ?: 0;
if ($verification && $verification['document']) $selectedGroupId = (int)$verification['document']['group_id'];
$selectedDetail = null;
$versions = [];
if ($selectedGroupId) {
    $candidate = paos_document_detail((int)$selectedGroupId);
    if ($candidate && paos_can_view($user,(int)$selectedGroupId)) {
        $selectedDetail = $candidate;
        $versions = paos_versions((int)$candidate['paos_id']);
    }
}
$page = max(1,(int)($_GET['page'] ?? 1));
$registry = paos_registry($user,$searchError === '' ? $search : '',$page,15);

$roleCss = [
    'department_head'=>'/assets/css/department_dashboard.css',
    'accounting'=>'/assets/css/accounting_dashboard.css',
    'superadmin'=>'/assets/css/superadmin_dashboard.css',
][$user['role']];
$roleName = ['department_head'=>'Department Head','accounting'=>'Accounting','superadmin'=>'Super Admin'][$user['role']];
$nav = [
    'department_head'=>[
        ['Dashboard','/department_head/departHead_dashboard.php'],
        ['Petition Groups','/department_head/departHead_petition_groups.php'],
        ['Instructors','/department_head/departHead_instructors.php'],
        ['Subjects','/department_head/departHead_subjects.php'],
        ['Students','/department_head/departHead_students.php'],
        ['Reports','/department_head/departHead_reports.php'],
        ['PAOS Documents','/paos_documents.php'],
        ['Approval Queue','/workflow.php'],
    ],
    'accounting'=>[
        ['Dashboard','/accounting/accounting_dashboard.php'],
        ['Instructor Rates','/accounting/accounting_dashboard.php#instructor-rates'],
        ['Assessments','/accounting/accounting_assessments.php'],
        ['Payment Verification','/accounting/accounting_payment.php'],
        ['PAOS Documents','/paos_documents.php'],
        ['Approval Queue','/workflow.php'],
    ],
    'superadmin'=>[
        ['Dashboard','/superadmin/admin.php'],
        ['Petition Management','/superadmin/admin_petition_management.php'],
        ['User Management','/superadmin/management.php?section=users'],
        ['Workflow Monitoring','/superadmin/admin_workflow.php'],
        ['Reports & Analytics','/superadmin/admin_report.php'],
        ['System Logs','/superadmin/admin_logs.php'],
        ['Settings','/superadmin/settings.php'],
        ['PAOS Documents','/paos_documents.php'],
    ],
][$user['role']];
$verificationClass = $verification ? match ($verification['result']) {
    'fully_approved'=>'paos_verify_green',
    'incomplete'=>'paos_verify_yellow',
    'rejected','cancelled'=>'paos_verify_red',
    default=>'paos_verify_gray',
} : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PAOS Documents | EVSU</title>
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url($roleCss)) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/workflow.css')) ?>">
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
                    <i class="fa-solid fa-bell" aria-hidden="true"></i>
                    <span class="notification_badge" id="notificationBadge" <?= $unreadNotificationCount ? '' : 'hidden' ?>><?= (int)$unreadNotificationCount ?></span>
                    <div class="notification_dropdown" id="notificationDropdown">
                        <div class="notification_header"><strong>Notifications</strong><button type="button" id="markAllRead">Mark all as read</button></div>
                        <?= render_notification_items($notifications) ?>
                    </div>
                </div>
                <div class="student_container">
                    <p><?= e($displayName) ?></p>
                    <span class="dropdown_arrow" aria-hidden="true">⌄</span>
                </div>
                <div class="profile_dropdown" id="profileDropdown">
                    <div class="profile_info"><p><?= e($user['email']) ?></p><span><?= e($profileLabel) ?></span></div>
                    <div class="profile_divider"></div>
                    <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
                </div>
            </div>
        </header>
    </div>
    <div class="main_content">
        <aside class="sidebar">
            <div class="sidebar_header"><h3><?= e(strtoupper($roleName)) ?></h3></div>
            <nav class="sidebar_nav" aria-label="Employee navigation">
                <?php foreach ($nav as [$label,$path]): ?>
                    <a class="workflow_nav_link<?= $path === '/paos_documents.php' ? ' is_active' : '' ?>" href="<?= e(url($path)) ?>"<?= $path === '/paos_documents.php' ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </aside>
        <main class="content">
            <div class="paos_page">
                <a class="back_link" href="<?= e(url(DASHBOARDS[$user['role']])) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Dashboard</a>
                <div class="studentwelcome">
                    <h3>PAOS Documents</h3>
                    <p>Registered Petition and Agreement to Offer A Course or Subject documents for your authorized scope.</p>
                </div>
                <?php messages($error); ?>
                <?php if (!paos_available()): ?>
                    <div class="paos_card"><div class="paos_card_body"><p class="paos_empty">The PAOS registry migration has not been applied. Run <code>tools/migrate_paos.php</code> after an authorized backup.</p></div></div>
                <?php else: ?>
                <form method="get" action="<?= e(url('/paos_documents.php')) ?>" class="paos_search" role="search">
                    <div class="paos_search_field">
                        <label for="control_no">Exact PAOS control number</label>
                        <input id="control_no" name="control_no" value="<?= e($search) ?>" maxlength="40" placeholder="EVSU-PAOS-2026-000001" autocomplete="off" spellcheck="false">
                    </div>
                    <button type="submit" class="paos_btn paos_btn_primary"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Verify / Search</button>
                    <?php if ($search !== ''): ?><a class="paos_btn paos_btn_ghost" href="<?= e(url('/paos_documents.php')) ?>">Clear</a><?php endif; ?>
                </form>
                <?php if ($searchError !== ''): ?><p class="paos_alert" role="alert"><?= e($searchError) ?></p><?php endif; ?>
                <?php if ($verification): ?>
                    <div class="paos_verify <?= e($verificationClass) ?>" role="status">
                        <strong><?= e($verification['label']) ?></strong>
                        <p>A control number alone is not proof of document authenticity. Authorized officers should compare the registered PDF, version, and SHA-256 hash below.</p>
                    </div>
                <?php endif; ?>

                <?php if ($selectedDetail): ?>
                    <?= paos_render_summary($selectedDetail) ?>
                    <div class="paos_detail_actions"><?= paos_render_actions($selectedDetail,$user,false) ?></div>
                    <?= paos_render_version_history($versions,(int)$selectedDetail['group_id']) ?>
                <?php elseif ($selectedGroupId): ?>
                    <div class="paos_card"><div class="paos_card_body"><p class="paos_empty">The requested PAOS record was not found in your authorized scope.</p></div></div>
                <?php endif; ?>

                <section class="paos_card">
                    <div class="paos_card_head"><div><p class="paos_eyebrow">REGISTRY</p><h3><?= $search !== '' ? 'Search result' : 'All registered PAOS documents' ?></h3></div><span class="paos_count"><?= (int)$registry['total'] ?> record<?= (int)$registry['total'] === 1 ? '' : 's' ?></span></div>
                    <div class="paos_card_body paos_table_wrap">
                        <?php if (!$registry['rows']): ?>
                            <p class="paos_empty"><?= $search !== '' ? 'No PAOS document matched that exact control number.' : 'No PAOS documents have been registered yet. A document is created only after Department Head approval and instructor assignment are committed.' ?></p>
                        <?php else: ?>
                        <div class="table_responsive">
                            <table class="reports_table paos_table">
                                <thead><tr>
                                    <th scope="col">Control No.</th>
                                    <th scope="col">Petition reference</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">AY / Semester</th>
                                    <th scope="col">Petitioners</th>
                                    <th scope="col">Instructor</th>
                                    <th scope="col">Stage</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Version</th>
                                    <th scope="col">Generated</th>
                                    <th scope="col">Last updated</th>
                                    <th scope="col">Actions</th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($registry['rows'] as $row): $canViewRow = paos_can_view($user,(int)$row['group_id']); ?>
                                    <tr>
                                        <td><strong class="paos_control"><?= e($row['control_no'] ?: 'Pending') ?></strong></td>
                                        <td><?= e($row['reference_no']) ?></td>
                                        <td><strong><?= e($row['subject_code']) ?></strong><span class="paos_sub"><?= e($row['subject_name']) ?></span></td>
                                        <td><?= e($row['academic_year']) ?><span class="paos_sub"><?= e($row['semester']) ?></span></td>
                                        <td><?= (int)$row['petitioner_count'] ?></td>
                                        <td><?= e($row['instructor'] ?: 'Not yet assigned') ?></td>
                                        <td><?= e(paos_stage_label((int)$row['current_stage'])) ?></td>
                                        <td><?= paos_render_status_badge($row) ?></td>
                                        <td><?= (int)$row['current_version'] > 0 ? 'v' . (int)$row['current_version'] : '—' ?></td>
                                        <td><?= paos_format_datetime($row['first_generated_at']) ?></td>
                                        <td><?= paos_format_datetime($row['updated_at']) ?></td>
                                        <td>
                                            <div class="paos_row_actions">
                                                <?php if ($canViewRow): ?>
                                                    <a class="paos_link" href="<?= e(url('/paos_documents.php?group_id=' . (int)$row['group_id'])) ?>">History</a>
                                                <?php endif; ?>
                                                <?php if ($canViewRow && (int)$row['current_version'] > 0 && $row['status'] !== 'generation_failed'): ?>
                                                    <a class="paos_link" target="_blank" rel="noopener" href="<?= e(paos_document_url((int)$row['group_id'],'view')) ?>">View</a>
                                                    <a class="paos_link" href="<?= e(paos_document_url((int)$row['group_id'],'download')) ?>">Download</a>
                                                <?php elseif ($canViewRow && $row['status'] === 'generation_failed' && (int)$row['current_version'] > 0): ?>
                                                    <a class="paos_link" target="_blank" rel="noopener" href="<?= e(paos_document_url((int)$row['group_id'],'view',(int)$row['current_version'])) ?>">Last good</a>
                                                <?php endif; ?>
                                                <?php if ($user['role'] === 'superadmin' && $canViewRow): ?>
                                                    <button type="button" class="paos_link js_edit_paos" data-group-id="<?= (int)$row['group_id'] ?>" data-control="<?= e($row['control_no'] ?: '') ?>">Edit PAOS</button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($registry['total'] > $registry['per_page']): ?>
                    <div class="paos_pagination">
                        <p>Showing <?= (int)(($registry['page']-1)*$registry['per_page']+1) ?>–<?= (int)min($registry['total'],$registry['page']*$registry['per_page']) ?> of <?= (int)$registry['total'] ?></p>
                        <div class="paos_page_buttons">
                            <?php $base = '/paos_documents.php?' . http_build_query(array_filter(['control_no'=>$search !== '' ? $search : null])); ?>
                            <a class="paos_page_btn<?= $registry['page'] <= 1 ? ' is_disabled' : '' ?>" href="<?= e(url($base . '&page=' . max(1,$registry['page']-1))) ?>" aria-label="Previous page"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                            <span>Page <?= (int)$registry['page'] ?> of <?= (int)$registry['pages'] ?></span>
                            <a class="paos_page_btn<?= $registry['page'] >= $registry['pages'] ? ' is_disabled' : '' ?>" href="<?= e(url($base . '&page=' . min($registry['pages'],$registry['page']+1))) ?>" aria-label="Next page"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
                        </div>
                    </div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<?php if ($user['role'] === 'superadmin'): ?>
<div class="reset_modal" id="editPaosModal" role="dialog" aria-modal="true" hidden>
    <div class="reset_modal_content">
        <div class="reset_modal_header"><h2>Edit PAOS (Correction Request)</h2><button type="button" class="reset_modal_close" onclick="document.getElementById('editPaosModal').hidden=true">&times;</button></div>
        <form method="post" action="<?= e(url('/paos_documents.php')) ?>" class="reset_modal_body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="paos_correction">
            <input type="hidden" name="group_id" id="ep_group_id">
            <p>Permanent control number: <strong id="ep_control"></strong> (protected, cannot be changed)</p>
            <label>Correction reason (required)
                <textarea name="correction_reason" required maxlength="255" rows="3"></textarea>
            </label>
            <label>Proposed correction detail
                <textarea name="correction_detail" rows="3"></textarea>
            </label>
            <p class="auth_message">Protected fields (control number, approval sequence, timestamps, officers, financial amounts, hashes, prior versions) cannot be overridden. This request is recorded in the audit trail.</p>
            <div class="reset_modal_footer">
                <button type="button" class="btn_reset_cancel" onclick="document.getElementById('editPaosModal').hidden=true">Cancel</button>
                <button type="submit" class="btn_primary">Save Correction Request</button>
            </div>
        </form>
    </div>
</div>
<script>
(function(){
    document.querySelectorAll('.js_edit_paos').forEach(btn=>{
        btn.addEventListener('click',function(){
            document.getElementById('ep_group_id').value=btn.dataset.groupId;
            document.getElementById('ep_control').textContent=btn.dataset.control;
            document.getElementById('editPaosModal').hidden=false;
        });
    });
})();
</script>
<?php endif; ?>
<script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
<script src="<?= e(asset_url('/assets/js/paos.js')) ?>"></script>
</body>
</html>
