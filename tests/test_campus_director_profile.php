<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/paos.php';
require_once dirname(__DIR__).'/app/employee_profile.php';
if(env('DB_DATABASE')!=='evsu_director_profile_20261203')throw new RuntimeException('Synthetic profile database required.');
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL);exit(1);});
$checks=[];
function profile_check(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks[]=$message;echo 'PASS: '.$message.PHP_EOL;}
db()->exec('START TRANSACTION READ ONLY');
$target=query("SELECT u.*,e.employee_id,e.employee_number,e.first_name,e.last_name,e.department_id FROM users u JOIN employees e USING(user_id) WHERE username='outside_director'")->fetch();
$original=query("SELECT u.*,e.employee_id,e.employee_number,e.first_name,e.last_name,e.department_id FROM evsu_director_visibility_20261203.users u JOIN evsu_director_visibility_20261203.employees e USING(user_id) WHERE username='outside_director'")->fetch();
profile_check($target['first_name']==='Bern' && $target['last_name']==='Synthetic Director','Personal name edits persisted for own employee');
profile_check((int)$target['department_id']===1 && (int)$target['auth_version']===(int)$original['auth_version']+1,'Approved correction changes only scope and increments credential version once');
foreach(['password_hash','role','is_active','must_change_password','email','username','employee_number'] as $field)profile_check($target[$field]===$original[$field],'Protected field preserved: '.$field);
$otherEmployees=query('SELECT * FROM employees WHERE employee_id<>? ORDER BY employee_id',[$target['employee_id']])->fetchAll();
profile_check($otherEmployees===query('SELECT * FROM evsu_director_visibility_20261203.employees WHERE employee_id<>? ORDER BY employee_id',[$target['employee_id']])->fetchAll(),'Other employee profiles unchanged');
$fields='user_id,password_hash,role,is_active,auth_version,must_change_password,email,username';
profile_check(query("SELECT {$fields} FROM users WHERE user_id<>? ORDER BY user_id",[$target['user_id']])->fetchAll()===query("SELECT {$fields} FROM evsu_director_visibility_20261203.users WHERE user_id<>? ORDER BY user_id",[$target['user_id']])->fetchAll(),'Other users retain passwords, roles, status, and authorization versions');
$requests=query("SELECT a.audit_id,a.actor_user_id,a.entity_id,a.details,r.actor_user_id AS reviewer,r.details AS review FROM audit_logs a LEFT JOIN audit_logs r ON r.action='employee_department_correction_reviewed' AND r.entity_id=a.audit_id WHERE a.action='employee_department_correction_requested' ORDER BY a.audit_id")->fetchAll();
profile_check(count($requests)>=2 && count(array_filter($requests,fn($r)=>(int)$r['actor_user_id']===(int)$target['user_id'] && (int)$r['entity_id']===(int)$target['employee_id'] && (int)$r['reviewer']===12))===count($requests),'Requests target signed-in employee and reviews record actual Super Admin');
profile_check(json_decode($requests[0]['review'],true)['decision']==='approved' && json_decode($requests[1]['review'],true)['decision']==='rejected','Both approved and declined decisions have append-only audit records');
profile_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='employee_department_correction_reviewed'")->fetchColumn()===count($requests),'Duplicate review and unauthorized POST do not add decisions');
profile_check(current_workflow_step(101)===3 && approved_workflow_prefix(101,2) && group_fully_paid(101),'Corrected account has an eligible Stage-3 group without a Director approval being fabricated');
profile_check(query('SELECT * FROM group_assessments ORDER BY group_assessment_id')->fetchAll()===query('SELECT * FROM evsu_director_visibility_20261203.group_assessments ORDER BY group_assessment_id')->fetchAll(),'Published financial calculations unchanged');
$oldVersions=query('SELECT * FROM evsu_director_visibility_20261203.paos_document_versions ORDER BY paos_version_id')->fetchAll();
foreach($oldVersions as $version){
    $actual=query('SELECT * FROM paos_document_versions WHERE paos_version_id=?',[$version['paos_version_id']])->fetch();
    if($actual!==$version || !hash_equals($version['sha256'],hash_file('sha256',paos_version_file($actual))))throw new RuntimeException('Historical PAOS revision changed');
}
profile_check(true,'All pre-existing PAOS snapshots, actors, signatories and PDF hashes unchanged');
db()->rollBack();
$work=trim(file_get_contents('/tmp/evsu-director-profile-path'));
file_put_contents($work.'/database-results.json',json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo count($checks).' focused database checks passed.'.PHP_EOL;
