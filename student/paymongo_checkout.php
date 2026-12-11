<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/paymongo.php';
try {
    $paymentId = filter_var($_GET['payment_id'] ?? '', FILTER_VALIDATE_INT);
    $attempt = $paymentId ? paymongo_owned_checkout((int) $paymentId, (int) $accountProfile['student_id']) : null;
    if (! $attempt || $attempt['status'] !== 'pending' || $attempt['checkout_state'] !== 'active'
        || ! paymongo_checkout_url_is_valid((string) $attempt['checkout_url'])) {
        throw new DomainException('Active checkout was not found for this student.');
    }
    header('Location: '.$attempt['checkout_url'], true, 303);
    exit;
} catch (Throwable $error) {
    http_response_code($error instanceof DomainException ? 404 : 503);
    exit($error instanceof DomainException ? 'Active checkout was not found.' : 'Checkout is temporarily unavailable.');
}
