<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/paos.php';

$user = current_user();
if (!$user) redirect('/employee/employee_login.php');
if (!in_array($user['role'],['student','department_head','accounting','superadmin','campus_director','vpaa','university_president'],true)) {
    http_response_code(403);
    exit('You do not have access to PAOS documents.');
}

$groupId = filter_var($_GET['group_id'] ?? '', FILTER_VALIDATE_INT);
if (!$groupId || $groupId < 1) { http_response_code(404); exit('PAOS document not found.'); }
if (!paos_available()) { http_response_code(503); exit('The PAOS registry is currently unavailable.'); }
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
if ($user['role'] === 'student' && ((int)($version['version_no'] ?? 0) !== 6 || !paos_final_v6_verified($document))) {
    http_response_code(404);
    exit('PAOS document not found.');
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
$filename = 'PAOS-' . ($safeControl !== '' ? $safeControl : 'document')
    . ($user['role'] === 'student' ? '-FINAL' : '-v' . (int)$version['version_no']) . '.pdf';

if ($mode === 'view' && ($_GET['embedded'] ?? '') !== '1') {
    $pdfUrl = url('/paos_document.php?' . http_build_query([
        'group_id'=>(int)$groupId,
        'mode'=>'view',
        'version'=>(int)$version['version_no'],
        'embedded'=>'1',
    ]));
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: private, no-store, max-age=0');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<link rel="icon" type="image/png" href="' . e(asset_url('/assets/icons/evsu_logo.png')) . '">'
        . '<title>' . e($filename) . ' | EVSU</title><style>html,body{width:100%;height:100%;margin:0}body{display:flex;flex-direction:column;background:#f1f3f5;font-family:Arial,sans-serif}.preview_header{display:flex;align-items:center;gap:10px;min-height:48px;padding:0 16px;background:#8b1210;color:#fff;font-size:14px;font-weight:700}.preview_header img{width:28px;height:28px;object-fit:contain}.preview_pdf{width:100%;height:calc(100% - 48px);height:calc(100dvh - 48px);border:0;background:#fff}</style></head><body>'
        . '<header class="preview_header"><img src="' . e(asset_url('/assets/icons/evsu_logo.png')) . '" alt="EVSU">' . e($filename) . '</header>'
        . '<iframe class="preview_pdf" title="PAOS document PDF preview" src="' . e($pdfUrl) . '"></iframe></body></html>';
    exit;
}

$embedded = $mode === 'view' && ($_GET['embedded'] ?? '') === '1';
if ($embedded) {
    header_remove('X-Frame-Options');
    header("Content-Security-Policy: frame-ancestors 'self'");
}
audit($user['role'] === 'student' ? 'paos_student_accessed' : 'paos_viewed',(int)$user['user_id'],(int)$groupId,'version ' . (int)$version['version_no'] . ' (' . $mode . ')');

header('Content-Type: application/pdf');
header('Content-Disposition: ' . ($mode === 'download' ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-PAOS-Status: ' . preg_replace('/[^a-z_]/','',(string)$document['status']));
header('X-PAOS-SHA256: ' . (string)$version['sha256']);
readfile($path);
