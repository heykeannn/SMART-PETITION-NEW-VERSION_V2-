<?php
if (!isset($user, $records) || ($user['role'] ?? '') !== 'student' || !is_array($records) || count($records) !== 1) {
    http_response_code(404);
    exit('Petition not found.');
}
http_response_code(200);
header('Content-Type: text/html; charset=UTF-8');
$record = $records[0];
$statusLabels = [
    'pending' => 'Pending',
    'under_review' => 'Under Review',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
    'cancelled' => 'Cancelled',
    'awaiting_payment' => 'Awaiting Payment',
    'completed' => 'Completed',
];
$status = (string)($record['status'] ?? 'pending');
$statusLabel = $statusLabels[$status] ?? ucwords(str_replace('_', ' ', $status));
$statusClass = preg_match('/^[a-z_]+$/D', $status) ? $status : 'unknown';
$documents = query(
    'SELECT document_id, original_filename, status FROM petition_documents WHERE petition_id=? ORDER BY document_id',
    [(int)$record['petition_id']]
)->fetchAll();
$finalPaos = null;
if (($user['role'] ?? '') === 'student' && $status === 'approved') {
    require_once __DIR__ . '/paos_view.php';
    $finalPaos = paos_student_final_document($user, (int)$record['group_id'], false);
    if ($finalPaos) $statusLabel = 'Fully Approved';
}
?>
<section id="petition-details-fragment" class="petition_details_fragment" aria-labelledby="petition-modal-title">
    <header class="petition_modal_header">
        <div>
            <p class="petition_modal_eyebrow">Petition reference <?= e($record['reference_no']) ?></p>
            <h2 id="petition-modal-title">Petition Details</h2>
        </div>
        <span class="petition_detail_status status_<?= e($statusClass) ?>" aria-label="Petition status: <?= e($statusLabel) ?>">
            <span class="dot" aria-hidden="true"></span><?= e($statusLabel) ?>
        </span>
    </header>

    <div class="petition_modal_body">
        <section class="petition_detail_subject" aria-label="Petition subject">
            <div class="subject_code"><?= e($record['subject_code']) ?></div>
            <h3 class="subject_name"><?= e($record['subject_name']) ?></h3>
        </section>

        <dl class="petition_detail_grid">
            <div class="petition_detail_item">
                <dt>Petition reference</dt><dd><?= e($record['reference_no']) ?></dd>
            </div>
            <div class="petition_detail_item">
                <dt>Group reference</dt><dd><?= e($record['group_reference_no'] ?? 'Not assigned') ?></dd>
            </div>
            <div class="petition_detail_item">
                <dt>Academic year</dt><dd><?= e($record['academic_year'] ?? 'Not available') ?></dd>
            </div>
            <div class="petition_detail_item">
                <dt>Semester</dt><dd><?= e($record['semester'] ?? 'Not available') ?></dd>
            </div>
            <div class="petition_detail_item">
                <dt>Declared grade</dt>
                <dd><?= e($record['declared_grade'] ?? 'Not applicable to this petition') ?></dd>
            </div>
            <div class="petition_detail_item">
                <dt>Assigned instructor</dt><dd><?= e($record['instructor'] ?? 'Not yet assigned') ?></dd>
            </div>
            <div class="petition_detail_item">
                <dt>Petitioners</dt><dd><?= (int)($record['current_petitioners'] ?? 0) ?></dd>
            </div>
            <?php if (!empty($record['reason'])): ?>
                <div class="petition_detail_item petition_detail_item_wide">
                    <dt>Petition reason</dt><dd><?= e($record['reason']) ?></dd>
                </div>
            <?php endif; ?>
        </dl>

        <?php if (!empty($record['administrative_cancellation_reason'])): ?>
            <section class="petition_detail_notice" aria-label="Administrative cancellation details">
                <h3>Administrative cancellation</h3>
                <p><strong>Reason:</strong> <?= e($record['administrative_cancellation_reason']) ?></p>
                <?php if (!empty($record['administrative_cancelled_at'])): ?>
                    <p><strong>Date:</strong> <time datetime="<?= e((new DateTimeImmutable((string)$record['administrative_cancelled_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(APP_DISPLAY_TIMEZONE))->format('c')) ?>"><?= e(app_display_datetime((string)$record['administrative_cancelled_at'])) ?></time></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="petition_detail_documents" aria-labelledby="petition-documents-title">
            <h3 id="petition-documents-title">Submitted documents</h3>
            <?php if ($documents): ?>
                <ul>
                    <?php foreach ($documents as $document): ?>
                        <li>
                            <span><strong><?= e($document['original_filename']) ?></strong><small><?= e(ucwords(str_replace('_', ' ', (string)$document['status']))) ?></small></span>
                            <a class="petition_document_view_button" href="<?= e(url('/document.php?id=' . (int)$document['document_id'] . '&view=1')) ?>" target="_blank" rel="noopener" title="View Document" data-tooltip="View Document" aria-label="View Document"><span class="petition_document_view_icon" aria-hidden="true"></span></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="petition_modal_empty">No documents were submitted with this petition.</p>
            <?php endif; ?>
        </section>

        <?php if ($finalPaos): ?>
            <section class="petition_detail_paos" aria-label="Final PAOS document">
                <div>
                    <h3>Final PAOS</h3>
                    <p><strong>Control number:</strong> <?= e($finalPaos['document']['control_no']) ?></p>
                    <p>Final PAOS Form — V6</p>
                </div>
                <?php if (paos_student_distribution_enabled()): ?>
                    <div class="petition_modal_actions">
                        <a class="btn_open" target="_blank" rel="noopener" href="<?= e(paos_document_url((int)$record['group_id'], 'view', 6)) ?>">View PAOS</a>
                        <a class="btn_open" href="<?= e(paos_document_url((int)$record['group_id'], 'download', 6)) ?>">Download PDF</a>
                    </div>
                <?php else: ?>
                    <p class="petition_modal_empty">Student access to the complete PAOS awaits institutional privacy authorization.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</section>
