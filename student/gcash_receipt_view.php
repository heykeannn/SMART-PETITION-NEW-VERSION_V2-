<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/gcash_receipt.php';

$user = require_role('student');
$student = profile($user);
$paymentId = filter_var($_GET['payment_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$relative = $paymentId ? query("SELECT pay.receipt_path
    FROM payments pay
    JOIN fee_assessments a ON a.assessment_id=pay.assessment_id
    JOIN petitions p ON p.petition_id=a.petition_id
    WHERE pay.payment_id=? AND p.student_id=? AND pay.provider='gcash'",
    [$paymentId, (int)$student['student_id']])->fetchColumn() : false;

$path = is_string($relative) && $relative !== '' ? gcash_receipt_resolve($relative) : null;
if ($path === null) {
    http_response_code(404);
    exit('Receipt not found.');
}

$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = gcash_receipt_mime_for_path($path);
$size = filesize($path);
header('Content-Type: ' . $mime);
if ($size !== false) header('Content-Length: ' . $size);
header('Content-Disposition: inline; filename="gcash-receipt-' . (int)$paymentId . '.' . $extension . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; sandbox");
readfile($path);
