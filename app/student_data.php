<?php
require_once __DIR__ . '/petitions.php';
$petitions = student_petitions((int)$accountProfile['student_id']);
$assessments = student_assessments((int)$accountProfile['student_id']);
$total_outstanding = 0;
foreach ($assessments as &$assessment) {
    $paidCents = money_cents($assessment['paid_amount']);
    $balance = max(0, money_cents($assessment['my_share']) - $paidCents) / 100;
    $total_outstanding += $balance;
    $assessment['status'] = $balance <= 0 && $paidCents > 0 ? 'paid' : ($paidCents > 0 ? 'partially_paid' : 'unpaid');
}
unset($assessment);
$assessedPetitions = array_column($assessments, 'petition_id');
$pending_assessments = array_filter($petitions, fn($p) => in_array($p['status'], ['pending','under_review','approved'], true) && !in_array($p['petition_id'], $assessedPetitions));
$approved_count = count(array_filter($petitions, fn($p) => $p['status'] === 'approved'));
