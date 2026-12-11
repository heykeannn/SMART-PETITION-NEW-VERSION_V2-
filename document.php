<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/petitions.php';
$user = require_role(['student','department_head']);
$profile = profile($user);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$document = query('SELECT d.*, p.student_id, s.department_id FROM petition_documents d JOIN petitions p ON p.petition_id=d.petition_id JOIN subjects s ON s.subject_id=p.subject_id WHERE d.document_id=?', [$id ?: 0])->fetch();
if (!$document || ($user['role']==='student' && (int)$document['student_id'] !== (int)$profile['student_id']) || ($user['role']==='department_head' && (int)$document['department_id'] !== (int)$profile['department_id'])) { http_response_code(404); exit('Document not found.'); }
if (!preg_match('/^[a-f0-9]{48}\.(pdf|png|jpg)$/D', $document['storage_key'])) { http_response_code(404); exit; }
$path = upload_directory() . '/' . $document['storage_key'];
if (!is_file($path)) { http_response_code(404); exit('Document not found.'); }
if (($_GET['view'] ?? '') === '1') {
    require_once __DIR__ . '/app/document_preview.php';
    if (!petition_stream_document_preview($document, $path)) { http_response_code(404); exit('Document preview is unavailable.'); }
    exit;
}
header('Content-Type: application/octet-stream');
// Fixed safe download name; user-supplied original filenames never become headers.
header('Content-Disposition: attachment; filename="grade-document.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
