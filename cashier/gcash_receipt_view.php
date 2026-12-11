<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$actor = require_role('cashier');
require_once dirname(__DIR__) . '/app/gcash_cashier.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/gcash_receipt.php';

$paymentId = filter_var($_GET['payment_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$row = $paymentId ? query("SELECT pay.receipt_path,p.group_id
    FROM payments pay JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
    JOIN petitions p ON p.petition_id=fa.petition_id JOIN petition_groups g ON g.group_id=p.group_id
    WHERE pay.payment_id=? AND pay.provider='gcash' AND fa.status='issued'
      AND g.status NOT IN ('cancelled','rejected')", [(int)$paymentId])->fetch() : false;
if (!$row || !gpc_actor_can_access_group($actor, (int)$row['group_id'])) {
    http_response_code(404);
    exit('Receipt not found.');
}
$path = gcash_receipt_resolve((string)$row['receipt_path']);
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
