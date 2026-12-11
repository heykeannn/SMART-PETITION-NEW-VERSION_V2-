<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/petitions.php';

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$identity = academic_identity_sql('s', 'v', 'p');
$records = query("SELECT p.*,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,t.academic_year,t.semester,
    st.student_number,st.first_name,st.last_name,pr.program_code,
    g.status AS group_status,
    aa.reason AS administrative_cancellation_reason,
    aa.created_at AS administrative_cancelled_at,
    COALESCE(NULLIF(TRIM(CONCAT(ae.first_name, ' ', ae.last_name)), ''), au.username) AS administrative_cancelled_by
    FROM petitions p
    JOIN petition_groups g ON g.group_id=p.group_id
    JOIN subjects s ON s.subject_id=p.subject_id
    {$identity['join']}
    JOIN semesters t ON t.semester_id=p.semester_id
    JOIN students st ON st.student_id=p.student_id
    JOIN programs pr ON pr.program_id=st.program_id
    LEFT JOIN petition_administrative_actions aa ON aa.group_id=p.group_id AND aa.action_type='cancelled'
    LEFT JOIN users au ON au.user_id=aa.actor_user_id
    LEFT JOIN employees ae ON ae.user_id=au.user_id
    WHERE p.petition_id=?", [$id])->fetchAll();
if (!$records) { http_response_code(404); exit('Petition not found.'); }
if (($_GET['fragment'] ?? '') === '1') {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: private, no-store, max-age=0');
    $record = $records[0];
    $documents = query('SELECT original_filename,status FROM petition_documents WHERE petition_id=? ORDER BY document_id',[(int)$record['petition_id']])->fetchAll();
    $statusBadge = static fn(string $status): string => in_array($status,['approved','completed'],true) ? 'approved' : ($status === 'pending' ? 'pending' : (in_array($status,['rejected','cancelled'],true) ? 'rejected' : 'review'));
    ?>
    <div class="petition_view_sections">
        <section class="petition_view_section" aria-labelledby="petitionViewSummaryTitle">
            <h4 id="petitionViewSummaryTitle">Petition and Student</h4>
            <dl class="petition_view_grid">
                <div><dt>Petition Reference</dt><dd><?= e($record['reference_no']) ?></dd></div>
                <div><dt>Petition Status</dt><dd><span class="petition_view_badge <?= e($statusBadge((string)$record['status'])) ?>"><?= e(ucwords(str_replace('_',' ',$record['status']))) ?></span></dd></div>
                <div><dt>Group Status</dt><dd><span class="petition_view_badge <?= e($statusBadge((string)$record['group_status'])) ?>"><?= e(ucwords(str_replace('_',' ',$record['group_status']))) ?></span></dd></div>
                <div><dt>Student</dt><dd><?= e($record['first_name'].' '.$record['last_name']) ?></dd></div>
                <div><dt>Student Number</dt><dd><?= e($record['student_number']) ?></dd></div>
                <div><dt>Subject</dt><dd><?= e($record['subject_code'].' — '.$record['subject_name']) ?></dd></div>
                <div><dt>Academic Term</dt><dd><?= e($record['academic_year'].' · '.$record['semester']) ?></dd></div>
                <div><dt>Declared Grade</dt><dd><?= e($record['declared_grade'] ?? 'Not applicable to this petition reason') ?></dd></div>
            </dl>
        </section>
        <section class="petition_view_section" aria-labelledby="petitionViewReasonTitle">
            <h4 id="petitionViewReasonTitle">Petition Reason</h4>
            <p><?= e($record['reason'] ?? 'No reason provided.') ?></p>
        </section>
        <?php if (!empty($record['administrative_cancellation_reason'])): ?>
        <section class="petition_view_section" aria-labelledby="petitionViewCancellationTitle">
            <h4 id="petitionViewCancellationTitle">Administrative Cancellation</h4>
            <dl class="petition_view_grid">
                <div class="petition_view_wide"><dt>Reason</dt><dd><?= e($record['administrative_cancellation_reason']) ?></dd></div>
                <?php if (!empty($record['administrative_cancelled_by'])): ?><div><dt>Cancelled By</dt><dd><?= e($record['administrative_cancelled_by']) ?></dd></div><?php endif; ?>
                <div><dt>Cancelled At</dt><dd><?= e(app_display_datetime($record['administrative_cancelled_at'] ?? null)) ?></dd></div>
            </dl>
        </section>
        <?php endif; ?>
        <section class="petition_view_section" aria-labelledby="petitionViewDocumentsTitle">
            <h4 id="petitionViewDocumentsTitle">Submitted Documents</h4>
            <?php if ($documents): ?>
            <ul class="petition_view_documents">
                <?php foreach ($documents as $document): ?><li><span><?= e($document['original_filename']) ?></span><span class="petition_view_badge"><?= e(ucwords(str_replace('_',' ',$document['status']))) ?></span></li><?php endforeach; ?>
            </ul>
            <?php else: ?><p>No submitted documents.</p><?php endif; ?>
        </section>
    </div>
    <?php
    exit;
}
$back = '/superadmin/admin_petition_management.php';
require dirname(__DIR__) . '/app/petition_detail.php';
