<?php
// Display only; authoritative amounts are calculated and persisted by group_accounting.php.
$formatAmount = static fn($value): string => cents_display(money_cents((string)$value));
$workflowEnabled = cashier_financial_workflow_enabled();
$workflowState = !$draft ? 'missing' : assessment_workflow_state((int)$draft['group_assessment_id']);
$assessmentStatus = !$draft ? 'Not calculated' : match ($workflowState) { 'issued'=>'Published', 'forwarded'=>'Forwarded to Cashier', default=>'Draft' };
$approvalStatus = ucwords(str_replace('_', ' ', $selectedGroup['status']));
$subjectMultiplier = $subjectType === 'LEC' ? '1.15' : ($subjectType === 'LAB' ? '1.20' : '');
$previewRateCents = $selectedGroup['hourly_rate'] !== null ? money_cents((string)$selectedGroup['hourly_rate']) : 0;
$previewUnitsTenths = 0;
try { if ($selectedGroup['subject_units'] !== null) $previewUnitsTenths = assessment_units_tenths((string)$selectedGroup['subject_units']); }
catch (DomainException) { $subjectTypeError = $subjectTypeError ?: 'Verified subject units are required before calculation.'; }
$hasFormulaSnapshot = $draft && isset($draft['subject_units'],$draft['number_of_weeks'],$draft['subject_type'],$draft['subject_multiplier'],$draft['unrounded_total']);
$draftIsLegacyFixed = $draft && $draft['rate_basis'] === 'fixed';
$editable = !$draft || ($draft['status'] === 'draft' && $workflowState !== 'forwarded');
$allocationCents = $draft ? money_cents((string)$draft['total_amount']) : 0;
$allocationCount = $draft ? (int)$draft['student_count'] : count($members);
$allocationShares = $allocationCount > 0 && $allocationCents >= $allocationCount
    ? assessment_allocate_shares($allocationCents,$allocationCount)
    : [];
$allocationSummary = [];
foreach ($allocationShares as $share) $allocationSummary[$share] = ($allocationSummary[$share] ?? 0) + 1;
$allocationLabels = [];
foreach ($allocationSummary as $cents=>$number) $allocationLabels[] = '₱'.$formatAmount(cents_decimal((int)$cents)).' × '.(int)$number;
$financialBlocker = !$assessmentSchemaReady ? 'The financial computation schema must be installed before calculation.'
    : (!$selectedGroup['assigned_faculty_id'] || !group_instructor_valid($selectedGroup) ? 'An eligible assigned instructor is required.'
    : ($previewRateCents < 1 ? 'Accounting must set a positive instructor hourly rate before calculation.'
    : ($previewUnitsTenths < 1 ? 'Valid positive academic units are required before calculation.'
    : (count($members) < 1 ? 'At least one eligible petitioner is required before calculation.'
    : (!$classificationSelectable && $subjectTypeError !== '' ? $subjectTypeError : '')))));
$initialMessage = $error ?: ($financialBlocker ?: ($subjectTypeError ?: 'Enter the authorized number of weeks to calculate the assessment.'));
?>
<article class="assessment_card">
    <section class="assessment_section" aria-labelledby="petitionHeading">
        <div class="assessment_heading"><h4 id="petitionHeading">Petition Information</h4><span class="status_badge green">Department Head approved</span></div>
        <?php messages(); ?>
        <dl class="assessment_details">
            <div><dt>Petition reference</dt><dd><?= e($selectedGroup['reference_no']) ?></dd></div>
            <div class="assessment_subject"><dt>Subject</dt><dd><?= e($selectedGroup['subject_code']) ?><span><?= e($selectedGroup['subject_name']) ?></span></dd></div>
            <div><dt>Academic year &amp; semester</dt><dd><?= e($selectedGroup['academic_year']) ?><span><?= e($selectedGroup['semester']) ?></span></dd></div>
            <div><dt>Assigned instructor</dt><dd><?= e($selectedGroup['instructor'] ?: 'Not yet assigned') ?></dd></div>
            <div><dt>Instructor hourly rate</dt><dd><?= $selectedGroup['hourly_rate'] === null ? 'Not set' : '₱'.$formatAmount($selectedGroup['hourly_rate']).' / hour' ?></dd></div>
            <div><dt>Subject type</dt><dd id="petitionSubjectType"><?= $subjectType ? e($subjectType) : 'Needs Accounting clarification' ?></dd></div>
            <div><dt>Subject units</dt><dd><?= $selectedGroup['subject_units'] === null ? 'Unavailable' : e($selectedGroup['subject_units']) ?></dd></div>
            <div><dt>Eligible petitioners</dt><dd><?= count($members) ?></dd></div>
            <div><dt>Current petition status</dt><dd><span class="status_badge <?= $selectedGroup['status'] === 'approved' ? 'green' : 'yellow' ?>"><?= e($approvalStatus) ?></span></dd></div>
        </dl>
    </section>
    <section class="assessment_section" aria-labelledby="configurationHeading">
        <div class="assessment_heading"><h4 id="configurationHeading">Financial Computation</h4></div>
        <?php if (!$editable && $error !== ''): ?><div class="assessment_info assessment_warning" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if ($draftIsLegacyFixed): ?>
            <div class="assessment_info assessment_warning">This legacy draft uses a fixed group total. Saving a new calculated draft will replace this draft only. Published payment obligations are never recalculated.</div>
        <?php endif; ?>
        <?php if ($editable): ?>
        <form method="post" class="assessment_config" id="assessmentForm" aria-describedby="calculationHelp"
            data-blocker="<?= e($financialBlocker) ?>" data-server-error="<?= e($error) ?>"
            data-rate-cents="<?= $previewRateCents ?>"
            data-units-tenths="<?= $previewUnitsTenths ?>"
            data-subject-type="<?= e((string)$subjectType) ?>"
            data-multiplier-hundredths="<?= $subjectType === 'LEC' ? 115 : ($subjectType === 'LAB' ? 120 : 0) ?>"
            data-petitioner-count="<?= count($members) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="save">
            <dl class="assessment_details assessment_formula_inputs">
                <div><dt>Assigned instructor</dt><dd><?= e($selectedGroup['instructor'] ?: 'Not yet assigned') ?></dd></div>
                <div><dt>Instructor hourly rate</dt><dd><?= $selectedGroup['hourly_rate'] === null ? 'Not set' : '₱'.$formatAmount($selectedGroup['hourly_rate']) ?></dd></div>
                <div><dt>Confirmed subject type</dt><dd id="confirmedSubjectType"><?= $subjectType ? e($subjectType) : 'Awaiting Accounting selection' ?></dd></div>
                <div><dt>Subject units</dt><dd><?= $selectedGroup['subject_units'] === null ? 'Unavailable' : e($selectedGroup['subject_units']) ?></dd></div>
                <div><dt>Subject type multiplier</dt><dd id="subjectMultiplier"><?= $subjectMultiplier !== '' ? e($subjectMultiplier) : 'Select subject type' ?></dd></div>
                <div><dt>Eligible petitioners</dt><dd><?= count($members) ?></dd></div>
            </dl>
            <?php if ($classificationSelectable): ?>
            <label for="subjectTypeInput">Subject Type (Accounting confirmation)
                <select name="subject_type" id="subjectTypeInput" required>
                    <option value="">Select actual subject type</option>
                    <option value="LEC" <?= $subjectType === 'LEC' ? 'selected' : '' ?>>Lecture</option>
                    <option value="LAB" <?= $subjectType === 'LAB' ? 'selected' : '' ?>>Laboratory</option>
                </select>
            </label>
            <?php endif; ?>
            <label for="weeksInput">Number of weeks (Accounting input)
                <input type="number" name="weeks" id="weeksInput" min="1" max="65535" step="1" required value="<?= e(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'save' ? post('weeks') : ($draft['number_of_weeks'] ?? '')) ?>" <?= $financialBlocker !== '' ? 'disabled' : '' ?>>
            </label>
            <div class="assessment_summary" id="calculationPreview" aria-live="polite">
                <div class="assessment_metric assessment_preview_formula"><span>Computation</span><strong id="formulaPreview">—</strong></div>
                <div class="assessment_metric"><span>Before rounding</span><strong id="rawTotalPreview">—</strong></div>
                <div class="assessment_metric"><span>Total assessment</span><strong id="totalPreview">—</strong></div>
                <div class="assessment_metric assessment_payable"><span>Individual payable allocation</span><strong id="allocationPreview">—</strong></div>
            </div>
            <button class="assessment_button" type="submit" disabled>Calculate &amp; Save Draft</button>
        </form>
        <div class="assessment_info" id="calculationHelp" role="status"><?= e($initialMessage) ?></div>
        <?php else: ?>
        <dl class="assessment_details">
            <div><dt>Total assessment</dt><dd>₱<?= $formatAmount($draft['total_amount']) ?></dd></div>
            <div><dt>Petitioner count at calculation</dt><dd><?= (int)$draft['student_count'] ?></dd></div>
            <div><dt>Individual payable allocation</dt><dd><?= $allocationLabels ? e(implode('; ',$allocationLabels)) : '—' ?></dd></div>
            <div><dt>Calculation status</dt><dd><?= e($assessmentStatus) ?></dd></div>
        </dl>
        <?php endif; ?>
    </section>
    <footer class="assessment_section assessment_actions" aria-label="Assessment actions">
        <a class="assessment_back" href="<?= e(url('/accounting/accounting_assessments.php')) ?>">&larr; Back to assessments</a>
        <?php if ($draft && $workflowEnabled && $workflowState === 'draft' && $assessmentSchemaReady && $hasFormulaSnapshot): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="forward"><button class="assessment_button assessment_publish" type="submit">Forward Assessment to Cashier</button></form>
        <?php elseif ($draft && $workflowEnabled && $workflowState === 'forwarded'): ?>
        <div class="assessment_info" role="status">Forwarded to Cashier. The assessment is not payable by students until Cashier publishes it.</div>
        <?php elseif ($draft && !$workflowEnabled && $workflowState === 'draft' && $assessmentSchemaReady && $hasFormulaSnapshot): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="publish"><button class="assessment_button assessment_publish" type="submit">Publish Assessment to Students</button></form>
        <?php elseif ($draft && $workflowState === 'issued'): ?>
        <a class="assessment_button" href="<?= e(url('/accounting/accounting_payment.php?group_id='.$id)) ?>">Record / Verify Payments</a>
        <?php endif; ?>
    </footer>
</article>
