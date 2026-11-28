<?php
// Display formatting only; calculation and persistence remain in group_accounting.php.
$formatAmount = static fn($value): string => number_format((float)$value, 2, '.', ',');
$assessmentStatus = !$draft ? 'Not calculated' : ($draft['status'] === 'issued' ? 'Published' : ucfirst($draft['status']));
$approvalStatus = ucwords(str_replace('_', ' ', $selectedGroup['status']));
?>
<article class="assessment_card">
    <section class="assessment_section" aria-labelledby="petitionHeading">
        <div class="assessment_heading"><h4 id="petitionHeading">Petition Information</h4><span class="status_badge green">Department Head approved</span></div>
        <?php messages($error); ?>
        <dl class="assessment_details">
            <div><dt>Petition reference</dt><dd><?= e($selectedGroup['reference_no']) ?></dd></div>
            <div class="assessment_subject"><dt>Subject</dt><dd><?= e($selectedGroup['subject_code']) ?><span><?= e($selectedGroup['subject_name']) ?></span></dd></div>
            <div><dt>Academic year &amp; semester</dt><dd><?= e($selectedGroup['academic_year']) ?><span><?= e($selectedGroup['semester']) ?></span></dd></div>
            <div><dt>Assigned instructor</dt><dd><?= e($selectedGroup['instructor'] ?: 'Not yet assigned') ?></dd></div>
            <div><dt>Instructor hourly rate</dt><dd><?= $selectedGroup['hourly_rate'] === null ? 'Not set' : '₱'.$formatAmount($selectedGroup['hourly_rate']).' / hour' ?></dd></div>
            <div><dt>Eligible petitioners</dt><dd><?= count($members) ?></dd></div>
            <div><dt>Current petition status</dt><dd><span class="status_badge <?= $selectedGroup['status'] === 'approved' ? 'green' : 'yellow' ?>"><?= e($approvalStatus) ?></span></dd></div>
        </dl>
    </section>
    <section class="assessment_section" aria-labelledby="configurationHeading">
        <div class="assessment_heading"><h4 id="configurationHeading">Compensation Configuration</h4></div>
        <?php if (!$draft || $draft['status'] === 'draft'): ?>
        <form method="post" class="assessment_config" id="assessmentForm" aria-describedby="calculationHelp">
            <?= csrf_field() ?><input type="hidden" name="action" value="save">
            <label for="basisSelect">Compensation basis<select name="basis" id="basisSelect" required><option value="hourly" <?= ($draft['rate_basis']??'hourly')==='hourly'?'selected':'' ?>>Hourly rate &#215; teaching hours</option><option value="fixed" <?= ($draft['rate_basis']??'')==='fixed'?'selected':'' ?>>Fixed total for this group</option></select></label>
            <div id="fixedField"><label for="rateInput">Fixed total (₱)<input type="number" name="rate" id="rateInput" min="0.01" step="0.01" max="9999999999.99" value="<?= e(($draft['rate_basis'] ?? '') === 'fixed' ? $draft['rate_amount'] : '') ?>"></label></div>
            <div id="hourlyField"><label for="hoursInput">Teaching hours<input type="number" name="hours" id="hoursInput" min="0.01" step="0.01" max="99999.99" value="<?= e($draft['teaching_hours']??'') ?>"></label></div>
            <div class="assessment_rate"><span>Instructor profile rate</span><strong><?= $selectedGroup['hourly_rate'] === null ? 'Not set' : '₱'.$formatAmount($selectedGroup['hourly_rate']).' / hour' ?></strong></div>
            <button class="assessment_button" type="submit">Calculate &amp; Save Draft</button>
        </form>
        <div class="assessment_info" id="calculationHelp">Hourly calculations use the current instructor profile rate. Manage rates in <a href="<?= e(url('/accounting/accounting_dashboard.php#instructor-rates')) ?>">Instructor Rate Management</a>. Fixed totals ignore teaching hours and the hourly rate. No additional fees are added.</div>
        <?php else: ?>
        <dl class="assessment_details">
            <div><dt>Compensation basis</dt><dd><?= $draft['rate_basis'] === 'hourly' ? 'Hourly rate × teaching hours' : 'Fixed total for this group' ?></dd></div>
            <div><dt><?= $draft['rate_basis'] === 'hourly' ? 'Applied hourly rate' : 'Fixed total' ?></dt><dd>₱<?= $formatAmount($draft['rate_amount']) ?></dd></div>
            <?php if ($draft['rate_basis'] === 'hourly'): ?><div><dt>Teaching hours</dt><dd><?= e($draft['teaching_hours']) ?></dd></div><?php endif; ?>
        </dl>
        <div class="assessment_info">Published assessments cannot be changed. Publication is the committed Accounting authorization used for PAOS version 2; saving a draft never updates the PAOS.</div>
        <?php endif; ?>
    </section>
    <section class="assessment_section" aria-labelledby="summaryHeading">
        <div class="assessment_heading"><h4 id="summaryHeading">Assessment Summary</h4><span class="status_badge <?= $draft && $draft['status'] === 'issued' ? 'green' : 'yellow' ?>"><?= e($assessmentStatus) ?></span></div>
        <?php
        $count = $draft ? (int)$draft['student_count'] : 0;
        $totalCents = $draft ? money_cents($draft['total_amount']) : 0;
        ?>
        <div class="assessment_summary">
            <div class="assessment_metric"><span>Total Instructor Compensation</span><strong><?= $draft ? '₱'.$formatAmount($draft['total_amount']) : '&mdash;' ?></strong></div>
            <div class="assessment_metric"><span>Total Eligible Students</span><strong><?= $draft ? $count : count($members) ?></strong><small><?= $draft ? 'At time of calculation' : 'Currently eligible' ?></small></div>
            <div class="assessment_metric assessment_payable"><span>Amount Payable per Student</span><strong><?= $draft && $count > 0 ? '₱'.$formatAmount(cents_decimal(intdiv($totalCents,$count))) : '&mdash;' ?></strong><?php if ($draft && $count > 0 && $totalCents % $count): ?><small>or ₱<?= $formatAmount(cents_decimal(intdiv($totalCents,$count)+1)) ?> to distribute remaining centavos exactly</small><?php endif; ?></div>
        </div>
        <?php if (!$draft): ?><p class="assessment_note">Calculate and save a draft to review the assessment amounts.</p><?php elseif ($draft['status'] !== 'draft'): ?><p class="assessment_note">Published <?= e($draft['published_at']) ?> UTC. Publication does not record a payment.</p><?php endif; ?>
        <details class="assessment_members"><summary>Eligible petitioners (<?= count($members) ?>)</summary>
            <div class="table_responsive"><table class="reports_table"><thead><tr><th scope="col">Student ID</th><th scope="col">Student</th></tr></thead><tbody>
            <?php foreach ($members as $member): ?><tr><td><?= e($member['student_number']) ?></td><td><?= e($member['name']) ?></td></tr><?php endforeach; ?>
            <?php if (!$members): ?><tr><td colspan="2">No eligible petitioners.</td></tr><?php endif; ?>
            </tbody></table></div>
        </details>
    </section>
    <footer class="assessment_section assessment_actions" aria-label="Assessment actions">
        <a class="assessment_back" href="<?= e(url('/accounting/accounting_assessments.php')) ?>">&larr; Back to assessments</a>
        <?php if ($draft && $draft['status'] === 'draft'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="publish"><button class="assessment_button assessment_publish" type="submit">Publish Assessment to Students</button></form>
        <?php elseif ($draft): ?>
        <a class="assessment_button" href="<?= e(url('/accounting/accounting_payment.php?group_id='.$id)) ?>">Record / Verify Payments</a>
        <?php endif; ?>
    </footer>
</article>
<script src="<?= e(url('/assets/js/accounting_assessment.js')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/accounting_assessment.js') ?>"></script>

