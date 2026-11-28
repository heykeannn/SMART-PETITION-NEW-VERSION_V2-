<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/paos.php';

$user = current_user();
if (!$user) redirect('/employee/employee_login.php');
if (!in_array($user['role'],['department_head','accounting','superadmin','campus_director','vpaa','university_president'],true)) {
    http_response_code(403);
    exit('You do not have access to PAOS documents.');
}

$groupId = filter_var($_GET['group_id'] ?? '', FILTER_VALIDATE_INT);
if (!$groupId || $groupId < 1) { http_response_code(404); exit('PAOS document not found.'); }
$document = paos_document((int)$groupId);
if (!$document || !paos_can_view($user,(int)$groupId)) { http_response_code(404); exit('PAOS document not found.'); }

$requestedVersion = null;
if (array_key_exists('version',$_GET)) {
    $requestedVersion = filter_var($_GET['version'], FILTER_VALIDATE_INT);
    if (!is_int($requestedVersion) || $requestedVersion < 1) { http_response_code(404); exit('PAOS version not found.'); }
}
$version = null;
if ($requestedVersion !== null) {
    $version = paos_version((int)$document['paos_id'],(int)$requestedVersion);
} else {
    if ($document['status'] === 'generation_failed') {
        http_response_code(409);
        exit('The current PAOS version failed to generate. Retry generation or open an explicit historical version.');
    }
    $current = (int)$document['current_version'];
    if ($current > 0) $version = paos_version((int)$document['paos_id'],$current);
}
if (!$version) { http_response_code(404); exit('PAOS version not found.'); }

try {
    $path = paos_version_file($version);
} catch (Throwable $error) {
    error_log('PAOS file integrity check failed for group ' . (int)$groupId . ': ' . get_class($error));
    http_response_code(409);
    exit('The stored PAOS file is unavailable or failed its integrity check. Please contact the system administrator.');
}

$mode = ($_GET['mode'] ?? 'view') === 'download' ? 'download' : 'view';
$safeControl = preg_replace('/[^A-Za-z0-9-]/','',(string)$document['control_no']);
$filename = 'PAOS-' . ($safeControl !== '' ? $safeControl : 'document') . '-v' . (int)$version['version_no'] . '.pdf';
audit('paos_viewed',(int)$user['user_id'],(int)$groupId,'version ' . (int)$version['version_no'] . ' (' . $mode . ')');

header('Content-Type: application/pdf');
header('Content-Disposition: ' . ($mode === 'download' ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-PAOS-Status: ' . preg_replace('/[^a-z_]/','',(string)$document['status']));
header('X-PAOS-SHA256: ' . (string)$version['sha256']);
readfile($path);
