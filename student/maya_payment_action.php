<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/maya.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
check_csrf();
$studentId = (int) $accountProfile['student_id'];
$action = (string) ($_POST['action'] ?? '');
try {
    if ($action === 'start') {
        $attempt = maya_start_assessment_checkout($studentId, (int) ($_POST['assessment_id'] ?? 0));
        if (($attempt['status'] ?? '') === 'paid') {
            maya_record_verified_payment($attempt);
            flash('Maya sandbox payment was verified for this synthetic assessment.');
            redirect('/student/student_payment.php');
        }
        $url = (string) ($attempt['checkout_url'] ?? '');
        if (!maya_checkout_url_is_valid($url)) {
            throw new DomainException('Maya sandbox checkout URL is invalid.');
        }
        header('Location: '.$url, true, 303);
        exit;
    }
    if ($action === 'check') {
        $assessmentId = (int) ($_POST['assessment_id'] ?? 0);
        $reference = (string) ($_POST['reference'] ?? '');
        $attempt = maya_reconcile_assessment($studentId, $assessmentId, $reference);
        $message = match ($attempt['status'] ?? '') {
            'paid' => 'Maya sandbox payment was verified and added to the synthetic assessment ledger.',
            'failed' => 'Maya reported a failed sandbox payment. No payment was recorded.',
            'expired' => 'The Maya sandbox checkout expired. No payment was recorded.',
            'cancelled' => 'The Maya sandbox checkout was cancelled. No payment was recorded.',
            'reconciliation_required' => 'Maya payment details need Cashier reconciliation. No payment was recorded.',
            default => 'Maya has not confirmed payment yet. Check again after checkout finishes.',
        };
        flash($message);
    } else {
        throw new DomainException('Invalid payment action.');
    }
} catch (Throwable $error) {
    flash($error instanceof DomainException ? $error->getMessage() : 'Maya sandbox payment is temporarily unavailable.');
}
redirect('/student/student_payment.php');

function maya_checkout_url_is_valid(string $url): bool {
    $parts = parse_url($url);
    return is_array($parts) && ($parts['scheme'] ?? '') === 'https'
        && in_array($parts['host'] ?? '', ['payments-web-sandbox.paymaya.com', 'payments-web-sandbox.maya.ph'], true)
        && !isset($parts['user']) && !isset($parts['pass']);
}
