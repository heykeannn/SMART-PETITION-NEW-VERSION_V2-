<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/academic_evidence.php';
$roles = array_values(array_filter(array_map('trim', explode(',', env('ACADEMIC_FOUNDATION_VERIFIER_ROLES', '')))));
require_role($roles ?: ['__academic_verifier_not_configured__']);
academic_foundation_verifier();
$proofId = filter_input(INPUT_GET, 'proof_id', FILTER_VALIDATE_INT);
if (!$proofId || $proofId < 1) { http_response_code(404); exit('Not found.'); }
$proof = query('SELECT storage_key,mime_type,original_filename FROM academic_proofs WHERE proof_id=?',[$proofId])->fetch();
if (!$proof || !in_array($proof['mime_type'],['application/pdf','image/jpeg','image/png'],true)) { http_response_code(404); exit('Not found.'); }
$path = upload_directory() . '/' . basename($proof['storage_key']);
if (!is_file($path)) { http_response_code(404); exit('Not found.'); }
header('Content-Type: '.$proof['mime_type']);
header('Content-Length: '.filesize($path));
header('Content-Disposition: inline; filename="'.rawurlencode($proof['original_filename']).'"');
header('X-Content-Type-Options: nosniff');
readfile($path);
