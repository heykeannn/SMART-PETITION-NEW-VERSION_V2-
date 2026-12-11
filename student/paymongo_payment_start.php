<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/paymongo.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
check_csrf();
try {
    $attempt = paymongo_start_checkout((int) $accountProfile['student_id'], (int) post('assessment_id'));
    if (($attempt['state'] ?? '') === 'active' && paymongo_checkout_url_is_valid((string) ($attempt['checkout_url'] ?? ''))) {
        header('Location: '.$attempt['checkout_url'], true, 303);
        exit;
    }
    flash('Payment verification is pending. Check Payment Assessment before starting another checkout.');
} catch (Throwable $error) {
    flash($error instanceof DomainException ? $error->getMessage() : 'PayMongo checkout is temporarily unavailable. No payment was marked paid.');
}
redirect('/student/student_payment.php');
