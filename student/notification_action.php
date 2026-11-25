<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_role('student');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('POST required.'); }
if (post('action') !== 'mark_all_read') { http_response_code(400); exit('Invalid notification action.'); }
query('UPDATE notifications SET is_read=1,read_at=COALESCE(read_at,UTC_TIMESTAMP()) WHERE user_id=? AND is_read=0', [$user['user_id']]);
header('Content-Type: application/json'); echo json_encode(['ok'=>true]);
