<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/app/paymongo.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo '{"error":"method_not_allowed"}';
    exit;
}
$length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($length > 1048576) {
    http_response_code(413);
    echo '{"error":"payload_too_large"}';
    exit;
}
$raw = file_get_contents('php://input', false, null, 0, 1048577);
if (! is_string($raw) || $raw === '' || strlen($raw) > 1048576) {
    http_response_code(400);
    echo '{"error":"invalid_payload"}';
    exit;
}
$signature = (string) ($_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '');
if ($signature === '') {
    foreach (function_exists('getallheaders') ? getallheaders() : [] as $name => $value) {
        if (strtolower((string) $name) === 'paymongo-signature') {
            $signature = (string) $value;
            break;
        }
    }
}
$config = paymongo_config();
if (! $config['configured'] || ! paymongo_verify_webhook_signature($raw, $signature, $config['webhook_secret'])) {
    http_response_code(401);
    echo '{"error":"unauthorized"}';
    exit;
}
try {
    $result = paymongo_process_webhook($raw, $signature);
    if (($result['status'] ?? '') === 'unavailable') {
        http_response_code(503);
        echo '{"error":"temporarily_unavailable"}';
        exit;
    }
    if (($result['status'] ?? '') === 'malformed') {
        http_response_code(400);
        echo '{"error":"malformed"}';
        exit;
    }
    http_response_code(200);
    echo json_encode(['received' => true, 'status' => (string) ($result['status'] ?? 'received')], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('PayMongo webhook processing failed: '.get_class($error));
    http_response_code(503);
    echo '{"error":"temporarily_unavailable"}';
}
