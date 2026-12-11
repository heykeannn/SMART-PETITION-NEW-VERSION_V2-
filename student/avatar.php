<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_role('student');
$method = $_SERVER['REQUEST_METHOD'];
header('Cache-Control: private, no-store');
if ($method !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
header('Location: ' . url('/assets/icons/student.png'), true, 302);
