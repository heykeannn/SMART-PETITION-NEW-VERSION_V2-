<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/academic_evidence.php';
if(env('DB_DATABASE')!=='evsu_prereq_browser_20261203')throw new RuntimeException('Use the synthetic fixture database only.');
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,get_class($e).': '.$e->getMessage()."\n");exit(1);});
$task=trim(file_get_contents('/tmp/evsu-simplified-eligibility-path'));
$fixture=json_decode(file_get_contents($task.'/focused-results.json'),true,512,JSON_THROW_ON_ERROR);
$checks=[];
function simplified_check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;echo 'PASS: '.$name."\n";}
function simplified_denied(callable $operation,string $message):void{
    try{$operation();}catch(DomainException $e){simplified_check(str_contains($e->getMessage(),$message),$message);return;}
    throw new RuntimeException('Expected rejection: '.$message);
}
function simplified_actor(string $role):array{
    $a=query('SELECT u.*,e.employee_id FROM users u LEFT JOIN employees e USING(user_id) WHERE username=?',['synthetic_'.$role])->fetch();
    $_SESSION=['user_id'=>(int)$a['user_id'],'auth_version'=>(int)$a['auth_version'],'last_seen'=>time()];return $a;
}
$target=(int)$fixture['target'];$pre=(int)$fixture['prerequisite'];$petition=(int)$fixture['petition_id'];
$p=query('SELECT p.group_id,p.student_id,d.document_id,pe.proof_id FROM petitions p JOIN petition_documents d USING(petition_id) JOIN petition_prerequisite_evidence pe USING(petition_id) WHERE p.petition_id=?',[$petition])->fetch();
simplified_check(program_subject_identity_is_structurally_valid($target,1),'UNVERIFIED exact target is structurally valid');
simplified_check(!program_subject_identity_is_structurally_valid($target,999999),'Wrong program association is rejected');
simplified_check(!program_subject_identity_is_structurally_valid(999999,1),'Missing subject identity is rejected');
db()->beginTransaction();
try{
    query("UPDATE program_subject_identities SET subject_title='' WHERE program_subject_identity_id=?",[$target]);
    simplified_check(!academic_evidence_subject_identity_is_uniquely_resolved((int)$p['student_id'],$target),'Incomplete exact identity remains blocked');
}finally{db()->rollBack();}
foreach(['1.0','2.8','3.0'] as $grade)simplified_check(petition_grade_preliminary_result($grade,'prerequisite')['state']==='passed','Passing prerequisite boundary '.$grade);
foreach(['0.9','3.1','5.0','INC'] as $grade)simplified_check(petition_grade_preliminary_result($grade,'prerequisite')['state']!=='passed','Nonpassing prerequisite remains blocked: '.$grade);
simplified_actor('student2');
simplified_denied(fn()=>academic_evidence_review((int)$p['proof_id'],'verified','Synthetic unauthorized review','passed'),'authorized verifier role');
$a=simplified_actor('department_head');
$faculty=(int)query("SELECT e.employee_id FROM employees e JOIN users u USING(user_id) WHERE u.username='synthetic_faculty'")->fetchColumn();
db()->beginTransaction();
try{
    query('UPDATE petition_groups SET assigned_faculty_id=? WHERE group_id=?',[$faculty,(int)$p['group_id']]);
    $approve=fn()=>process_group_approval((int)$p['group_id'],'department_head',1,'approved','',(int)$a['employee_id']);
    simplified_denied($approve,'target-subject evidence');
    verify_petition_document((int)$p['document_id'],'verified',(int)$a['employee_id']);
    simplified_denied($approve,'Every submitted prerequisite must be explicitly verified as passed');
    academic_evidence_review((int)$p['proof_id'],'verified','Synthetic original inspected; prerequisite row grade 2.8.','passed');
    simplified_check(query('SELECT verification_status FROM academic_proofs WHERE proof_id=?',[(int)$p['proof_id']])->fetchColumn()==='verified','Department Head verifies evidence while subject identity remains UNVERIFIED');
    $approve();
    simplified_check(query("SELECT status FROM petition_approvals WHERE group_id=? AND sequence_no=1",[(int)$p['group_id']])->fetchColumn()==='approved','Department Head approval accepts verified evidence without manual identity status');
    simplified_check((int)query("SELECT COUNT(*) FROM program_subject_identities WHERE program_subject_identity_id IN (?,?) AND identity_review_status='UNVERIFIED' AND source_reference IS NULL AND reviewed_by IS NULL AND reviewed_at IS NULL",[$target,$pre])->fetchColumn()===2,'Review and approval never fabricate identity verification records');
}finally{db()->rollBack();}
simplified_check(query('SELECT status FROM petition_documents WHERE document_id=?',[(int)$p['document_id']])->fetchColumn()==='pending'
    &&query('SELECT verification_status FROM academic_proofs WHERE proof_id=?',[(int)$p['proof_id']])->fetchColumn()==='pending'
    &&(int)query('SELECT COUNT(*) FROM petition_approvals WHERE group_id=?',[(int)$p['group_id']])->fetchColumn()===0,'Temporary review/approval checks roll back; synthetic petition remains pending');
file_put_contents($task.'/review-results.json',json_encode($checks,JSON_PRETTY_PRINT)."\n");
echo count($checks)." structural, grade and Department Head checks passed.\n";
