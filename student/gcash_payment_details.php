<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';

header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}
$assessmentId = filter_var($_GET['assessment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$assessment = null;
if ($assessmentId !== false) {
    foreach (student_assessments((int)$accountProfile['student_id']) as $row) {
        if ((int)$row['id'] === $assessmentId) { $assessment = $row; break; }
    }
}
if (!$assessment || ($assessment['group_status'] ?? '') === 'cancelled') {
    http_response_code(404);
    echo json_encode(['error' => 'Assessment not found.']);
    exit;
}
$shareCents = money_cents((string)$assessment['my_share']);
$paidCents = money_cents((string)$assessment['paid_amount']);
$payableCents = max(0, $shareCents - $paidCents);
if ($payableCents === 0) {
    http_response_code(409);
    echo json_encode(['error' => 'This assessment has no outstanding balance.']);
    exit;
}
$settings = gcash_payment_settings();
$subjectCode = (string)($assessment['subject_code'] ?? '');
$subjectTitle = (string)($assessment['subject_title'] ?? '');
if ($subjectCode === '' || $subjectTitle === '') {
    $subject = query('SELECT s.subject_code,s.subject_name FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id JOIN subjects s ON s.subject_id=p.subject_id WHERE a.assessment_id=? AND p.student_id=?',
        [$assessmentId, (int)$accountProfile['student_id']])->fetch();
    $subjectCode = $subjectCode ?: (string)($subject['subject_code'] ?? '');
    $subjectTitle = $subjectTitle ?: (string)($subject['subject_name'] ?? '');
}
echo json_encode([
    'assessment_id' => (int)$assessment['id'],
    'reference' => (string)$assessment['reference_no'],
    'subject' => trim($subjectCode.' — '.$subjectTitle),
    'assessed_share' => cents_decimal($shareCents),
    'amount_to_pay' => cents_decimal($payableCents),
    'gcash_available' => $settings !== null,
    'gcash_account_number' => $settings['account_number'] ?? null,
    'qr_url' => $settings ? gcash_qr_url() : null,
], JSON_THROW_ON_ERROR);
