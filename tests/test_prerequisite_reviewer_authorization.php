<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/academic_evidence.php';
if(env('DB_DATABASE')!=='evsu_prereq_browser_20261203')throw new RuntimeException('Use the synthetic fixture only.');
function auth_check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo "PASS: $name\n";}
function auth_denied(callable $f,string $needle):void{try{$f();}catch(DomainException $e){auth_check(str_contains($e->getMessage(),$needle),$needle);return;}throw new RuntimeException('Unauthorized action accepted');}
function reviewer_actor(string $role):array{$a=query('SELECT u.*,e.employee_id,e.department_id FROM users u JOIN employees e USING(user_id) WHERE username=?',['synthetic_'.$role])->fetch();$_SESSION=['user_id'=>(int)$a['user_id'],'auth_version'=>(int)$a['auth_version'],'last_seen'=>time()];return $a;}
$group=(int)query('SELECT group_id FROM petitions WHERE subject_id=22 LIMIT 1')->fetchColumn();
$a=reviewer_actor('superadmin');
auth_denied(fn()=>process_group_approval($group,'superadmin',1,'approved','',(int)$a['employee_id']),'cannot make approval decisions');
auth_denied(fn()=>academic_evidence_review(1,'verified','Synthetic unauthorized test','passed'),'authorized verifier role');
$a=reviewer_actor('department_head');
db()->beginTransaction();
try{
 query("INSERT INTO departments(department_code,department_name) VALUES('SYN-OTHER','Synthetic Other Department')");$other=(int)db()->lastInsertId();
 query('UPDATE employees SET department_id=? WHERE employee_id=?',[$other,(int)$a['employee_id']]);
 auth_denied(fn()=>academic_evidence_review(1,'verified','Synthetic wrong department','passed'),'outside your department');
 $document=(int)query('SELECT document_id FROM petition_documents WHERE petition_id=(SELECT MIN(petition_id) FROM petitions) LIMIT 1')->fetchColumn();
 auth_denied(fn()=>verify_petition_document($document,'rejected',(int)$a['employee_id']),'not authorized to verify documents');
}finally{db()->rollBack();}
auth_check(query('SELECT verification_status FROM academic_proofs WHERE proof_id=1')->fetchColumn()==='verified','Denied review does not alter the proof');
echo "Reviewer authorization checks passed.\n";
