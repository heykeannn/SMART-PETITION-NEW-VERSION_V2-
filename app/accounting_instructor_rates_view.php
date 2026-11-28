<section class="report_section" id="instructor-rates" aria-labelledby="instructor-rate-title">
    <h4 class="section_title" id="instructor-rate-title">Instructor Rate Management</h4>
    <p>Accounting manages hourly rates for all departments. Changes apply to new calculations, not published assessments.</p>
    <?php messages($rateError); ?>
    <form method="get" class="assessment_form" action="<?= e(url('/accounting/accounting_dashboard.php')) ?>#instructor-rates">
        <label>Search instructor or employee number<input name="instructor_search" maxlength="100" value="<?= e($rateSearch) ?>" placeholder="Name or employee number"></label>
        <button type="submit" class="btn_open">Search</button>
    </form>
    <div class="table_responsive"><table class="reports_table">
        <thead><tr><th>Instructor</th><th>Department</th><th>Rank</th><th>Rate / hr</th><th>Update Rate (PHP)</th></tr></thead>
        <tbody>
        <?php foreach ($rateInstructors as $instructor): ?>
        <tr>
            <td><?= e($instructor['name']) ?><br><small><?= e($instructor['employee_number']) ?></small></td>
            <td><?= e($instructor['department_name'] ?? '') ?></td><td><?= e($instructor['academic_rank']) ?></td>
            <td><?= $instructor['hourly_rate'] === null ? 'Not Set' : e('₱' . number_format((float)$instructor['hourly_rate'], 2, '.', ',')) ?></td>
            <td><form method="post" class="assessment_form" action="<?= e(url('/accounting/accounting_dashboard.php')) ?>#instructor-rates">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_rate"><input type="hidden" name="faculty_id" value="<?= (int)$instructor['faculty_id'] ?>">
                <label for="rate-<?= (int)$instructor['faculty_id'] ?>">Hourly rate for <?= e($instructor['name']) ?>
                <input id="rate-<?= (int)$instructor['faculty_id'] ?>" type="number" name="hourly_rate" min="0" max="9999999999.99" step="0.01" required value="<?= e($instructor['hourly_rate'] ?? '') ?>"></label>
                <button type="submit" class="btn_open">Save Rate</button>
            </form></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rateInstructors): ?><tr><td colspan="5">No instructors found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
