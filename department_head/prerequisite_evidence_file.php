<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/petitions.php';
$user=current_user();
if(!$user||($user['role']??'')!=='department_head'){http_response_code(403);exit('Forbidden');}
$profile=profile($user);
$proofId=filter_var($_GET['proof_id']??'',FILTER_VALIDATE_INT);
if(!$proofId){http_response_code(404);exit('Evidence not found.');}
if(!petition_submission_schema_ready()){http_response_code(404);exit('Evidence not found.');}
$proof=query("SELECT proof.storage_key,proof.original_filename,proof.mime_type,subject.department_id
    FROM petition_prerequisite_evidence pe JOIN petitions p ON p.petition_id=pe.petition_id
    JOIN petition_groups g ON g.group_id=p.group_id JOIN subjects subject ON subject.subject_id=g.subject_id
    JOIN academic_proofs proof ON proof.proof_id=pe.proof_id
    WHERE pe.proof_id=? AND subject.department_id=? LIMIT 1",[$proofId,(int)$profile['department_id']])->fetch();
if(!$proof){http_response_code(404);exit('Evidence not found.');}
$path=upload_directory(false).'/'.(string)$proof['storage_key'];
if(!is_file($path)){http_response_code(404);exit('Evidence file unavailable.');}
header('Content-Type: '.(string)$proof['mime_type']);
header('Content-Length: '.(string)filesize($path));
header('Content-Disposition: inline; filename="'.str_replace(['"',"\r","\n"],'_',basename((string)$proof['original_filename'])).'"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
