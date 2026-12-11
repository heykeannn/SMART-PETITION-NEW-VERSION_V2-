<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/academic_evidence.php';
if(env('DB_DATABASE')!=='evsu_prereq_browser_20261203')throw new RuntimeException('Synthetic database only.');
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,get_class($e).': '.$e->getMessage()."\n");exit(1);});
$task=trim(file_get_contents('/tmp/evsu-actual-submission-path'));
$account=json_decode(file_get_contents($task.'/synthetic-account.json'),true,512,JSON_THROW_ON_ERROR);
$student=query('SELECT * FROM students WHERE student_id=?',[(int)$account['student_id']])->fetch();
$user=query('SELECT * FROM users WHERE user_id=?',[(int)$account['user_id']])->fetch();
$other=query("SELECT st.* FROM students st JOIN users u USING(user_id) WHERE u.username='synthetic_student'")->fetch();
$context=['subject'=>38,'curriculum_subject_id'=>38,'semester'=>7,'academic_year'=>'2023-2024'];
$offering=petition_application_offering($student,$context);
$checks=[];
function availability_check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;echo 'PASS: '.$name."\n";}
availability_check(str_contains(petition_submission_blocker($student,$offering),'already have an active petition'),'Duplicate matches active catalog subject/term constraint');
try{save_petition($user,$student,$context,[]);throw new RuntimeException('Duplicate accepted');}
catch(DomainException $e){availability_check(str_contains($e->getMessage(),'already have an active petition'),'Final save rejects duplicate before attempting file storage');}
availability_check(petition_submission_blocker($other,$offering)==='','Open group remains available to another eligible student');
$group=query('SELECT group_id FROM petition_groups WHERE program_subject_identity_id=38 AND semester_id=7')->fetchColumn();
db()->beginTransaction();
try{
    query("UPDATE petition_groups SET status='approved' WHERE group_id=?",[(int)$group]);
    availability_check(str_contains(petition_submission_blocker($other,$offering),'no longer accepting submissions'),'Approved group is reported before upload/persistence');
    query("UPDATE petition_groups SET status='under_review' WHERE group_id=?",[(int)$group]);
    $employee=(int)query("SELECT e.employee_id FROM employees e JOIN users u USING(user_id) WHERE u.username='synthetic_department_head'")->fetchColumn();
    query("INSERT INTO petition_approvals(group_id,sequence_no,approval_role,approver_id,status,remarks,acted_at) VALUES(?,1,'department_head',?,'approved','Synthetic availability fixture',UTC_TIMESTAMP())",[(int)$group,$employee]);
    availability_check(str_contains(petition_submission_blocker($other,$offering),'after Department Head approval'),'Department Head approval closes collection even if group remains under review');
}finally{db()->rollBack();}
availability_check(query('SELECT status FROM petition_groups WHERE group_id=?',[(int)$group])->fetchColumn()==='pending','Temporary closed-group test changes rolled back');
$p=query("SELECT p.petition_id,p.prerequisite_configuration_id,d.status AS document_status,proof.verification_status,
    (SELECT COUNT(*) FROM petition_document_ocr_claims c WHERE c.document_id=d.document_id) AS claims,
    d.sha256 AS target_hash,proof.sha256 AS prerequisite_hash FROM petitions p
    JOIN petition_documents d USING(petition_id) JOIN petition_prerequisite_evidence pe USING(petition_id)
    JOIN academic_proofs proof USING(proof_id) WHERE p.student_id=? AND p.subject_id=38",[(int)$student['student_id']])->fetchAll();
availability_check(count($p)===1,'Only one application saved for the synthetic student');
availability_check($p[0]['document_status']==='pending'&&$p[0]['verification_status']==='pending','Target and prerequisite originals remain pending Department Head review');
availability_check((int)$p[0]['prerequisite_configuration_id']===39&&(int)$p[0]['claims']===1,'Saved canonical configuration and target OCR claim retained');
availability_check(hash_equals($p[0]['target_hash'],$p[0]['prerequisite_hash']),'Same screenshot is preserved independently in both evidence records');
file_put_contents($task.'/availability-results.json',json_encode($checks,JSON_PRETTY_PRINT)."\n");
echo count($checks)." focused availability and persistence checks passed.\n";
