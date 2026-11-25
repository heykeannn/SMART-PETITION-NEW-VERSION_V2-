<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/system_settings.php';

header('Content-Type: application/json; charset=utf-8');
$user = require_role('superadmin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

$value = post('require_evsu_email');
if (!in_array($value, ['0', '1'], true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Invalid setting value.']);
    exit;
}

try {
    set_require_evsu_email($value === '1', (int)$user['user_id']);
    echo json_encode(['ok' => true, 'enabled' => $value === '1']);
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'The setting could not be saved. Please try again.']);
}
