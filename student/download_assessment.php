<?php
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/petitions.php';
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$row = null;
foreach (student_assessments((int)$accountProfile['student_id'], true) as $assessment) {
    if ((int)$assessment['id'] === (int)$id) { $row=$assessment; break; }
}if (!$row) { http_response_code(404); exit('Assessment not found.'); }
?>
<!DOCTYPE html><html lang="en"><head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>"><meta charset="UTF-8"><title>EVSU Assessment</title><link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head><body>
<main class="auth_message"><h1>EVSU Petition Assessment</h1><p><?= e($displayName) ?> — <?= e($accountProfile['student_number']) ?></p>
<p>Reference: <?= e($row['reference_no']) ?></p><p><?= e($row['subject_code'] . ' — ' . $row['subject_title']) ?></p>
<p>Instructor: <?= e($row['instructor'] ?: 'Not yet assigned') ?></p>
<p>Term: <?= e($row['academic_year'].' '.$row['semester']) ?></p>
<p>Total compensation: PHP <?= e($row['total_fee']) ?> | Students sharing: <?= e($row['student_count'] ?? 'Not recorded') ?></p>
<p>My assessment: PHP <?= e($row['my_share']) ?> | Verified payments: PHP <?= e($row['paid_amount']) ?></p><p>This assessment is not a payment receipt.</p><a href="<?= e(url('/student/student_payment.php')) ?>">Back to assessments</a></main></body></html>
