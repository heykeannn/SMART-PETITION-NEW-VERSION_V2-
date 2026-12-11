<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/maya.php';
$reference = (string) ($_GET['reference'] ?? '');
try {
    $studentId = (int) $accountProfile['student_id'];
    if (!preg_match('/^EVSUM-[A-Z0-9]{24}$/D', $reference)) {
        throw new DomainException('Maya returned without a valid payment reference.');
    }
    $serviceAttempt = maya_service_request('GET', '/api/internal/maya/attempts/'.$reference.'?'.http_build_query(['student_id' => $studentId]))['body'];
    $assessmentId = (int) ($serviceAttempt['assessment_id'] ?? 0);
    if ($assessmentId < 1) {
        throw new DomainException('Maya sandbox attempt not found.');
    }
    $attempt = maya_reconcile_assessment($studentId, $assessmentId, $reference);
    if (($attempt['status'] ?? '') === 'paid') {
        flash('Maya sandbox payment was verified and added to the synthetic assessment ledger.');
    } elseif (($attempt['status'] ?? '') === 'failed') {
        flash('Maya reported a failed sandbox payment. No payment was recorded.');
    } elseif (($attempt['status'] ?? '') === 'cancelled') {
        flash('The Maya sandbox checkout was cancelled. No payment was recorded.');
    } elseif (($attempt['status'] ?? '') === 'expired') {
        flash('The Maya sandbox checkout expired. No payment was recorded.');
    } else {
        flash('Maya returned to the portal. Payment remains unverified; check the status again from Payment Assessment.');
    }
} catch (Throwable $error) {
    flash($error instanceof DomainException ? $error->getMessage() : 'Maya payment status could not be verified. No payment was recorded.');
}
redirect('/student/student_payment.php');
