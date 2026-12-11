<div class="report_section">
    <h4 class="section_title">Department Head Approved Petitions</h4>
    <div class="table_card_container">
        <div class="table_toolbar">
            <div class="search_box"><input type="search" id="searchInput" placeholder="Search reference or subject" aria-label="Search petitions"></div>
            <div class="filter_box"><select id="statusFilter" aria-label="Assessment status"><option value="">All statuses</option><option>FOR ASSESSMENT</option><option>DRAFT</option><option>FORWARDED</option><option>PUBLISHED</option></select></div>
        </div>
        <div class="table_responsive"><table class="reports_table">
            <thead><tr><th>Reference</th><th>Subject</th><th>Instructor</th><th>Petitioners</th><th>Instructor Rate</th><th>Total Assessment</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($subject_summary as $row): ?>
                <tr data-assessment-status="<?= e($row['status']) ?>">
                    <td class="ref_code"><?= e($row['reference']) ?></td>
                    <td><div class="subject_cell"><span class="subject_code"><?= e($row['subject_code']) ?></span><span class="subject_title"><?= e($row['subject_title']) ?></span></div></td>
                    <td><?= e($row['instructor'] ?: 'Not yet assigned') ?></td><td><?= (int)$row['petitioners'] ?></td>
                    <td><?= $row['rate_amount'] !== null ? e('₱' . number_format((float)$row['rate_amount'], 2, '.', ',')).' / '.e($row['rate_basis'] === 'hourly' ? 'hour' : 'group') : ($row['hourly_rate'] !== null ? e('₱' . number_format((float)$row['hourly_rate'], 2, '.', ',')).' / hour' : 'Not Set') ?></td>
                    <td><?= $row['total_amount'] !== null ? e('₱' . number_format((float)$row['total_amount'], 2, '.', ',')) : 'Pending assessment' ?></td>
                    <td><span class="status_badge <?= $row['status']==='PUBLISHED'?'green':'yellow' ?>"><?= e($row['status']) ?></span></td>
                    <td><a class="btn_open" href="<?= e(url('/accounting/accounting_assessments.php?id='.$row['group_id'])) ?>">Open</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$subject_summary): ?><tr><td colspan="8">No Department Head approved petitions available.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
        <div class="table_footer">Showing <?= count($subject_summary) ?> petition group(s)</div>
    </div>
</div>
<script src="<?= e(url('/assets/js/accounting_filter.js')) ?>"></script>
