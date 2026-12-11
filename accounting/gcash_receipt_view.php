<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_role('accounting');
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/gcash_receipt.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    exit('Method not allowed.');
}
$paymentId = filter_var($_GET['payment_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$relative = $paymentId ? query("SELECT pay.receipt_path
    FROM payments pay JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
    WHERE pay.payment_id=? AND pay.provider='gcash' AND pay.currency='PHP' AND fa.status='issued'",
    [(int)$paymentId])->fetchColumn() : false;
$path = is_string($relative) && $relative !== '' ? gcash_receipt_resolve($relative) : null;
if ($path === null) {
    http_response_code(404);
    exit('Receipt not found.');
}
$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$size = filesize($path);
header('Content-Type: ' . gcash_receipt_mime_for_path($path));
if ($size !== false) header('Content-Length: ' . $size);
header('Content-Disposition: inline; filename="gcash-receipt-' . (int)$paymentId . '.' . $extension . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; sandbox");
readfile($path);
