<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'cashier'; require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/cashier_preview.php';
require_once dirname(__DIR__) . '/app/cashier_workflow.php';
require_once dirname(__DIR__) . '/app/group_payment_certification.php';
cashier_preview_require_schema();
$workflowEnabled = cashier_financial_workflow_enabled();
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$workflowEnabled) { http_response_code(403); exit('Cashier financial workflow is disabled.'); }
    foreach (['amount','total_amount','rate_amount','hourly_rate','individual_amount'] as $forbiddenField) {
        if (array_key_exists($forbiddenField, $_POST)) { http_response_code(400); exit('Cashier cannot modify financial amounts.'); }
    }
    try {
        $postId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if (!$postId) throw new DomainException('Assessment not found.');
        $action = post('action');
        if ($action === 'verify_petition') {
            check_csrf();
            if (env('GPC_ACCOUNTING_APPROVAL_REQUIRED', '0') !== '1') throw new DomainException('Cashier group payment verification is unavailable in this runtime.');
            $publishedAssessment = cashier_preview_assessment($postId);
            if (!$publishedAssessment || $publishedAssessment['status'] !== 'issued') throw new DomainException('Published group assessment not found.');
            gpc_certify((int)$publishedAssessment['group_assessment_id'], post('confirm_verification') === 'yes');
            flash('Petition Verified.');
            redirect('/cashier/assessment_queue.php?id=' . $postId);
        }
        elseif ($action === 'publish') cashier_publish_group_assessment($postId);
        elseif ($action === 'return') return_group_assessment_to_accounting($postId, post('reason'));
        else throw new DomainException('Invalid Cashier assessment action.');
        flash($action === 'publish' ? 'Assessment published to eligible students.' : 'Assessment returned to Accounting with the recorded reason.');
        redirect($action === 'return' ? '/cashier/assessment_queue.php' : '/cashier/assessment_queue.php?id=' . $postId);
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}
$groups = $workflowEnabled
    ? cashier_assessment_groups()
    : array_values(array_filter(cashier_preview_groups(), static fn(array $row): bool => in_array($row['status'], ['DRAFT', 'PUBLISHED'], true)));
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$filtered = array_values(array_filter($groups, static function (array $row) use ($search): bool {
    return $search === '' || mb_stripos($row['reference'] . ' ' . $row['subject_code'] . ' ' . $row['subject_title'], $search) !== false;
}));
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$group = null; $assessment = false; $obligations = []; $members = []; $shares = []; $workflowState = ''; $gpcCertification = null; $gpcEligibility = null;
if ($id) {
    foreach ($groups as $candidate) if ((int)$candidate['group_id'] === $id) $group = $candidate;
    if (!$group) { http_response_code(404); exit('Assessment not found.'); }
    $assessment = cashier_preview_assessment($id);
    if (!$assessment) { http_response_code(404); exit('Saved assessment not found.'); }
    if ($assessment) $workflowState = $workflowEnabled ? assessment_workflow_state((int)$assessment['group_assessment_id']) : $assessment['status'];
    if ($assessment && $workflowEnabled && $workflowState === 'forwarded') {
        $members = eligible_group_members($id);
        if ($members && count($members) === (int)$assessment['student_count']) $shares = assessment_allocate_shares(money_cents((string)$assessment['total_amount']), count($members));
    }
    if ($workflowState === 'issued' || $group['status'] === 'PUBLISHED') $obligations = payment_obligations($id);
    if (($workflowState === 'issued' || $group['status'] === 'PUBLISHED') && env('GPC_ACCOUNTING_APPROVAL_REQUIRED', '0') === '1' && gpc_schema_ready()) {
        $gpcCertification = gpc_certification_for_group($id);
        if (!$gpcCertification || $gpcCertification['validity_status'] !== 'valid') $gpcEligibility = gpc_current_evidence((int)$assessment['group_assessment_id']);
    }
}
?>
<!DOCTYPE html><html lang="en"><head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="app-base" content="<?= e(base_path()) ?>"><title>Assessment Queue | Cashier</title><link rel="stylesheet" href="<?= e(url('/assets/css/accounting_dashboard.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/cashier_ui.css')) ?>"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css"><script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body><div class="main"><div class="main2"><?php require __DIR__ . '/components/cashier_header.php'; ?></div><div class="main_content"><?php require __DIR__ . '/components/cashier_sidebar.php'; ?><main class="content cashier_content">
<div class="studentwelcome"><h3>Assessment Queue</h3><p><?= $workflowEnabled ? 'Review Accounting computations and publish unchanged assessments for student payment.' : 'Read-only view of existing Accounting assessment records. Financial workflow actions are disabled.' ?></p></div>
<?php messages($error); ?>
<?php if (!$id): ?>
    <div class="table_card_container">
        <form method="get" class="table_toolbar cashier_toolbar"><label>Search group or subject<input type="search" name="q" value="<?= e($search) ?>" placeholder="Group reference or subject"></label><button type="submit">Search</button></form>
        <div class="table_responsive"><table class="reports_table"><thead><tr><th>Group Reference</th><th>Subject</th><th>Instructor</th><th>Petitioners</th><th>Assessment Total</th><th>Status</th><th>Action</th></tr></thead><tbody>
        <?php foreach ($filtered as $row): ?><tr><td><span class="ref_code"><?= e($row['reference']) ?></span></td><td><?= e($row['subject_code'] . ' — ' . $row['subject_title']) ?></td><td><?= e($row['instructor'] ?? '—') ?></td><td><?= (int)$row['petitioners'] ?></td><td><?= $row['total_amount'] !== null ? '₱' . e(number_format((float)$row['total_amount'], 2, '.', ',')) : '—' ?></td><td><span class="cashier_status_badge<?= in_array($row['status'], ['PUBLISHED','FORWARDED'], true) ? ' is_issued' : '' ?>"><?= $row['status'] === 'PUBLISHED' ? 'Published' : ($row['status'] === 'FORWARDED' ? 'Forwarded' : 'Draft') ?></span></td><td><a class="cashier_view_button" href="<?= e(url('/cashier/assessment_queue.php?id=' . (int)$row['group_id'])) ?>"><i class="fa-regular fa-eye" aria-hidden="true"></i> View</a></td></tr><?php endforeach; ?>
        <?php if (!$filtered): ?><tr><td class="cashier_empty_state" colspan="7">No saved assessment records match this search.</td></tr><?php endif; ?></tbody></table></div>
    </div>
<?php else: ?><article class="assessment_card cashier_detail_card">
    <header class="cashier_assessment_header">
        <div class="cashier_assessment_heading">
            <p class="cashier_group_reference">Group reference: <?= e($group['reference']) ?></p>
            <h4><?= e($group['subject_code'] . ' — ' . $group['subject_title']) ?></h4>
        </div>
        <span class="cashier_status_badge<?= ($group['status'] === 'PUBLISHED' || $workflowState === 'issued') ? ' is_issued' : '' ?>"><?= ($group['status'] === 'PUBLISHED' || $workflowState === 'issued') ? 'Published' : ($workflowState === 'forwarded' ? 'Forwarded' : 'Draft') ?></span>
    </header>
    <dl class="assessment_details cashier_assessment_details">
        <div><dt>Assigned instructor</dt><dd><?= e($group['instructor'] ?? '—') ?></dd></div>
        <div><dt>Instructor rate snapshot</dt><dd>₱<?= e(number_format((float)$assessment['rate_amount'], 2, '.', ',')) ?></dd></div>
        <div><dt>Subject units / weeks</dt><dd><?= e(($assessment['subject_units'] ?? $assessment['curriculum_units'] ?? '—') . ' / ' . ($assessment['number_of_weeks'] ?? '—')) ?></dd></div>
        <div><dt>Subject type / multiplier</dt><dd><?= e(($assessment['subject_type'] ?? '—') . ' / ' . ($assessment['subject_multiplier'] ?? '—')) ?></dd></div>
        <div><dt>Petitioners</dt><dd><?= (int)$assessment['student_count'] ?></dd></div>
        <div class="cashier_assessment_total"><dt>Total assessment</dt><dd>₱<?= e(number_format((float)$assessment['total_amount'], 2, '.', ',')) ?></dd></div>
    </dl>
    <?php if ($workflowEnabled && $workflowState === 'forwarded'): ?>
        <h5 class="cashier_eligible_title">Eligible petitioners and individual payment shares</h5>
        <?php if ($members && count($members) === count($shares)): ?>
        <div class="table_card_container"><div class="table_responsive"><table class="reports_table"><thead><tr><th>Student</th><th>Student Reference</th><th>Proposed Share</th></tr></thead><tbody><?php foreach ($members as $index => $member): ?><tr><td><?= e($member['name']) ?></td><td><?= e($member['student_number']) ?></td><td>₱<?= e(cents_display($shares[$index])) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
        <section class="cashier_assessment_actions" aria-labelledby="cashierActionsHeading">
            <div class="cashier_actions_intro"><h5 id="cashierActionsHeading">Assessment Actions</h5><p class="cashier_guidance_text">Publishing issues these saved individual shares without changing Accounting’s computation.</p></div>
            <div class="cashier_actions_controls">
                <form method="post" class="cashier_publish_form"><?= csrf_field() ?><input type="hidden" name="action" value="publish"><button class="assessment_button assessment_publish cashier_primary_action" type="submit"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> Publish Assessment to Students</button></form>
                <div class="cashier_return_action">
                    <button class="cashier_secondary_action" type="button" id="toggleReturnReason" aria-expanded="false" aria-controls="returnReasonPanel"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Return to Accounting</button>
                    <form method="post" id="returnReasonPanel" class="cashier_return_form" hidden><?= csrf_field() ?><input type="hidden" name="action" value="return"><label for="returnReason">Correction reason</label><textarea id="returnReason" name="reason" minlength="10" maxlength="500" required placeholder="Explain what Accounting needs to correct (10–500 characters)."></textarea><div class="cashier_return_form_actions"><button class="cashier_primary_action" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send back to Accounting</button><button class="cashier_cancel_action" type="button" id="cancelReturnReason">Cancel</button></div></form>
                </div>
            </div>
        </section>
        <?php else: ?><p class="cashier_empty_state" role="status">The eligible petitioner list changed. This assessment cannot be published until Accounting reviews it.</p><?php endif; ?>
    <?php elseif ($workflowState === 'issued' || $group['status'] === 'PUBLISHED'): ?>
        <h5 class="cashier_verified_payments_title">Existing issued assessments and verified payments</h5>
        <div class="table_card_container cashier_verified_payments"><div class="table_responsive"><table class="reports_table"><thead><tr><th>Student</th><th>Student Reference</th><th>Amount Due</th><th>Verified Paid</th></tr></thead><tbody><?php foreach ($obligations as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e($row['student_number']) ?></td><td>₱<?= e(number_format((float)$row['amount'], 2, '.', ',')) ?></td><td>₱<?= e(number_format((float)$row['paid_amount'], 2, '.', ',')) ?></td></tr><?php endforeach; ?><?php if (!$obligations): ?><tr><td class="cashier_empty_state" colspan="4">No issued student obligations are recorded for this group.</td></tr><?php endif; ?></tbody></table></div></div>
        <?php if ($gpcCertification && $gpcCertification['validity_status'] === 'valid'): ?><p class="cashier_verified_state" role="status">Petition Verified. Certification <?= e($gpcCertification['certification_reference']) ?>.</p>
        <?php elseif ($gpcEligibility && $gpcEligibility['eligible']): ?><form method="post" class="cashier_assessment_actions"><?= csrf_field() ?><input type="hidden" name="action" value="verify_petition"><input type="hidden" name="confirm_verification" value="yes"><button class="assessment_button assessment_publish cashier_primary_action" type="submit"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Verify Petition</button></form>
        <?php elseif ($gpcEligibility): ?><p class="cashier_empty_state">Petition verification is unavailable: <?= e(implode(' ', $gpcEligibility['reasons'])) ?></p><?php endif; ?>
    <?php endif; ?>
</article><?php endif; ?>
</main></div></div><script src="<?= e(url('/assets/js/cashier_assessment_actions.js')) ?>"></script><script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script></body></html>
