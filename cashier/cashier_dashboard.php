<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'cashier'; require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/cashier_preview.php';
require_once dirname(__DIR__) . '/app/cashier_workflow.php';
cashier_preview_require_schema();
$workflowEnabled = cashier_financial_workflow_enabled();
$groups = $workflowEnabled ? cashier_assessment_groups() : cashier_preview_groups();
$forwarded = array_values(array_filter($groups, static fn(array $row): bool => $row['status'] === 'FORWARDED'));
$issued = array_values(array_filter($groups, static fn(array $row): bool => $row['status'] === 'PUBLISHED'));
$assessed = $workflowEnabled ? $groups : array_values(array_filter($groups, static fn(array $row): bool => in_array($row['status'], ['DRAFT', 'PUBLISHED'], true)));
$fullyPaid = 0;
foreach ($issued as $group) if (group_fully_paid((int)$group['group_id'])) $fullyPaid++;
$outstanding = 0;
$assessedCents = 0;
$collectedCents = 0;
$countedAssessments = [];
foreach (payment_obligations() as $obligation) {
    $assessmentId = (int)($obligation['assessment_id'] ?? 0);
    if ($assessmentId < 1 || isset($countedAssessments[$assessmentId])) continue;
    $countedAssessments[$assessmentId] = true;
    $amountCents = money_cents((string)$obligation['amount']);
    $paidCents = money_cents((string)$obligation['paid_amount']);
    $assessedCents += $amountCents;
    $collectedCents += $paidCents;
    $outstanding += max(0, $amountCents - $paidCents);
}
?>
<!DOCTYPE html><html lang="en"><head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="app-base" content="<?= e(base_path()) ?>"><title>Cashier Dashboard | EVSU</title>
<link rel="stylesheet" href="<?= e(url('/assets/css/accounting_dashboard.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>"><link rel="stylesheet" href="<?= e(url('/assets/css/cashier_ui.css')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
<script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head><body><div class="main"><div class="main2"><?php require __DIR__ . '/components/cashier_header.php'; ?></div>
<div class="main_content"><?php require __DIR__ . '/components/cashier_sidebar.php'; ?><main class="content cashier_content">
<div class="studentwelcome"><h3>Cashier Dashboard</h3><p><?= $workflowEnabled ? 'Review and publish unchanged Accounting assessments for student payment.' : 'Review existing assessment records.' ?></p></div>
<?php messages(); ?>
<div class="reports_container">
    <section class="report_section" aria-labelledby="cashier-overview-title">
        <h4 id="cashier-overview-title" class="section_title">Assessment Overview</h4>
        <div class="dashboard_cards cashier_overview_cards">
            <article id="card2" class="report_card"><span>FORWARDED ASSESSMENTS</span><h2><?= count($forwarded) ?></h2><i class="fa-solid fa-inbox cashier_metric_icon" aria-hidden="true"></i></article>
            <article id="card3" class="report_card"><span>EXISTING ISSUED ASSESSMENTS</span><h2><?= count($issued) ?></h2><i class="fa-solid fa-file-invoice-dollar cashier_metric_icon" aria-hidden="true"></i></article>
            <article id="card4" class="report_card"><span>FULLY PAID GROUPS</span><h2><?= $fullyPaid ?></h2><i class="fa-solid fa-circle-check cashier_metric_icon" aria-hidden="true"></i></article>
            <article id="card5" class="report_card"><span>OUTSTANDING PAYMENTS</span><h2>₱<?= e(cents_display($outstanding)) ?></h2><i class="fa-solid fa-wallet cashier_metric_icon" aria-hidden="true"></i></article>
            <article class="report_card cashier_metric_assessed"><span>TOTAL ASSESSED</span><h2>₱<?= e(cents_display($assessedCents)) ?></h2><i class="fa-solid fa-chart-column cashier_metric_icon" aria-hidden="true"></i></article>
            <article class="report_card cashier_metric_collected"><span>TOTAL COLLECTED</span><h2>₱<?= e(cents_display($collectedCents)) ?></h2><i class="fa-solid fa-money-bill-transfer cashier_metric_icon" aria-hidden="true"></i></article>
        </div>
    </section>
    <section class="report_section" aria-labelledby="cashier-assessment-records-title">
        <h4 id="cashier-assessment-records-title" class="section_title"><?= $workflowEnabled ? 'Cashier Assessment Queue' : 'Existing Assessment Records' ?></h4>
        <div class="table_card_container"><div class="table_responsive"><table class="reports_table"><thead><tr><th>Group Reference</th><th>Subject</th><th>Instructor</th><th>Petitioners</th><th>Assessment Total</th><th>Status</th><th>Action</th></tr></thead><tbody>
        <?php foreach ($assessed as $row): ?><tr><td><span class="ref_code"><?= e($row['reference']) ?></span></td><td><?= e($row['subject_code'] . ' — ' . $row['subject_title']) ?></td><td><?= e($row['instructor'] ?? '—') ?></td><td><?= (int)$row['petitioners'] ?></td><td><?= $row['total_amount'] !== null ? '₱' . e(number_format((float)$row['total_amount'], 2, '.', ',')) : '—' ?></td><td><span class="cashier_status_badge<?= $row['status'] === 'PUBLISHED' ? ' is_issued' : '' ?>"><?= $row['status'] === 'PUBLISHED' ? 'Published' : ($row['status'] === 'FORWARDED' ? 'Forwarded to Cashier' : 'Draft') ?></span></td><td><a class="cashier_view_button" href="<?= e(url('/cashier/assessment_queue.php?id=' . (int)$row['group_id'])) ?>"><i class="fa-regular fa-eye" aria-hidden="true"></i> View</a></td></tr><?php endforeach; ?>
        <?php if (!$assessed): ?><tr><td class="cashier_empty_state" colspan="7">No saved assessment records are available.</td></tr><?php endif; ?></tbody></table></div></div>
    </section>
</div>
</main></div></div>
<script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
</body></html>
