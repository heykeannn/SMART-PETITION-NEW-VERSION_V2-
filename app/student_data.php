<?php
require_once __DIR__ . '/petitions.php';
$petitions = student_petitions((int)$accountProfile['student_id']);
require_once __DIR__ . '/paos_view.php';
foreach ($petitions as $studentPetition) {
    if (($studentPetition['status'] ?? '') === 'approved' && !empty($studentPetition['group_id'])) {
        try { paos_notify_finalized_students((int)$studentPetition['group_id']); }
        catch (Throwable $error) { error_log('PAOS student notification recovery failed for group ' . (int)$studentPetition['group_id'] . ': ' . get_class($error)); }
    }
}
$assessments = student_assessments((int)$accountProfile['student_id'], !empty($includeCancelledAssessments));
$total_outstanding = 0;
foreach ($assessments as &$assessment) {
    if (($assessment['status'] ?? '') === 'cancelled' || ($assessment['group_status'] ?? '') === 'cancelled') {
        $assessment['status'] = 'cancelled';
        continue;
    }
    $paidCents = money_cents($assessment['paid_amount']);
    $balance = max(0, money_cents($assessment['my_share']) - $paidCents) / 100;
    $total_outstanding += $balance;
    // A student-submitted GCash receipt awaiting Cashier approval changes the
    // displayed state only; the outstanding balance stays on verified payments.
    $pendingPayment = (int)($assessment['pending_payment_id'] ?? 0);
    if ($balance <= 0 && $paidCents > 0) {
        $assessment['status'] = 'paid';
    } elseif ($pendingPayment > 0) {
        $assessment['status'] = 'pending_verification';
    } elseif ($paidCents > 0) {
        $assessment['status'] = 'partially_paid';
    } else {
        $assessment['status'] = 'unpaid';
    }
}
unset($assessment);
$assessedPetitions = array_column($assessments, 'petition_id');
$pending_assessments = array_filter($petitions, fn($p) => in_array($p['status'], ['pending','under_review','approved'], true) && !in_array($p['petition_id'], $assessedPetitions));
$approved_count = count(array_filter($petitions, fn($p) => $p['status'] === 'approved'));
