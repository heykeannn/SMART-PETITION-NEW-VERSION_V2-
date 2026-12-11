<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/academic_evidence.php';
require_once dirname(__DIR__).'/app/paos.php';
if(env('DB_DATABASE')!=='evsu_prereq_browser_20261203')throw new RuntimeException('Synthetic database only.');
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL.$e->getTraceAsString().PHP_EOL);exit(1);});
$task=trim(file_get_contents('/tmp/evsu-multiple-batches-path'));
$http=json_decode(file_get_contents($task.'/http-results.json'),true,512,JSON_THROW_ON_ERROR);
$baseline=json_decode(file_get_contents($task.'/historical-baseline.json'),true,512,JSON_THROW_ON_ERROR);
$accounts=json_decode(file_get_contents($task.'/accounts.json'),true,512,JSON_THROW_ON_ERROR);
$groupId=(int)$http['batch'];$checks=[];
function batch_check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;echo 'PASS: '.$name.PHP_EOL;}
function batch_denied(callable $action,string $message):void{try{$action();}catch(DomainException $e){batch_check(str_contains($e->getMessage(),$message),'Rejected: '.$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
function batch_actor(string $role):array{
    $actor=query('SELECT u.user_id,u.auth_version,e.employee_id,e.department_id FROM users u JOIN employees e USING(user_id) WHERE u.role=? AND u.is_active=1 ORDER BY e.employee_id LIMIT 1',[$role])->fetch();
    if(!$actor)throw new RuntimeException('Missing synthetic role '.$role);
    $_SESSION=['user_id'=>(int)$actor['user_id'],'auth_version'=>(int)$actor['auth_version'],'last_seen'=>time()];return $actor;
}
foreach($baseline['queries'] as $key=>$sql)batch_check(query($sql)->fetchAll()===$baseline['snapshot'][$key],'Historical '.$key.' unchanged before new approval');
foreach($baseline['files'] as $path=>$hash)batch_check($hash!==null&&is_file($path)&&hash_equals($hash,hash_file('sha256',$path)),'Historical PAOS PDF intact: '.basename($path));
$student=query('SELECT * FROM students WHERE student_id=?',[$accounts[2]['student_id']])->fetch();
$offering=petition_application_offering($student,['subject'=>22,'curriculum_subject_id'=>22,'semester'=>7,'academic_year'=>'2023-2024']);
batch_check((int)petition_open_batch($offering)['group_id']===$groupId,'Resolver chooses the single open batch over approved history');
db()->beginTransaction();
try{
    query("INSERT INTO petition_groups(reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners) VALUES(?,22,22,7,1)",['SYN-AMBIG-'.bin2hex(random_bytes(5))]);
    batch_denied(fn()=>petition_open_batch($offering),'More than one open petition batch');
}finally{db()->rollBack();}
$members=query('SELECT p.petition_id,d.document_id,d.status FROM petitions p JOIN petition_documents d USING(petition_id) WHERE p.group_id=?',[$groupId])->fetchAll();
batch_check(count($members)===3&&count(array_filter($members,static fn(array $m):bool=>$m['status']==='pending'))===3,'Three applications and original target documents begin pending review');
$dh=batch_actor('department_head');
$faculty=(int)query('SELECT assigned_faculty_id FROM petition_groups WHERE group_id=23')->fetchColumn();
assign_group_instructor($groupId,$faculty);
batch_denied(fn()=>process_group_approval($groupId,'department_head',1,'approved','Synthetic batch test',(int)$dh['employee_id']),'verify each petition');
foreach($members as $member)verify_petition_document((int)$member['document_id'],'verified',(int)$dh['employee_id'],(int)$dh['department_id']);
batch_denied(fn()=>process_group_approval($groupId,'department_head',1,'approved','Synthetic batch test',(int)$dh['employee_id']),'Every submitted prerequisite');
$proofs=query('SELECT pe.proof_id FROM petition_prerequisite_evidence pe JOIN petitions p USING(petition_id) WHERE p.group_id=?',[$groupId])->fetchAll();
batch_check(count($proofs)===3,'Each new batch student retains separate prerequisite evidence');
foreach($proofs as $proof)academic_evidence_review((int)$proof['proof_id'],'verified','Synthetic original evidence reviewed: prerequisite grade 2.8.','passed');
process_group_approval($groupId,'department_head',1,'approved','Synthetic batch originals verified',(int)$dh['employee_id']);
$document=paos_document($groupId);$oldDocument=$baseline['snapshot']['paos'][0];
batch_check($document&&(int)$document['current_version']===1&&(int)$document['paos_id']!==(int)$oldDocument['paos_id']&&$document['control_no']!==$oldDocument['control_no'],'Department Head approval generates independent PAOS V1 and control number');
batch_denied(fn()=>petition_open_batch($offering),'no longer accepting submissions');
$accounting=batch_actor('accounting');
batch_check(paos_can_view(['role'=>'accounting','user_id'=>$accounting['user_id']],$groupId),'Accounting can access new batch PAOS');
save_group_assessment($groupId,'6');publish_group_assessment($groupId);
$document=paos_document($groupId);
batch_check((int)$document['current_version']===2,'New batch assessment generates its own PAOS V2');
$obligations=query("SELECT a.assessment_id,a.amount FROM fee_assessments a JOIN petitions p USING(petition_id) WHERE p.group_id=? AND a.status='issued' ORDER BY a.assessment_id",[$groupId])->fetchAll();
batch_check(count($obligations)===3,'Only new batch members receive its three assessments');
batch_denied(fn()=>process_group_approval($groupId,'accounting',2,'approved','Synthetic batch test',(int)$accounting['employee_id']),'Full payment');
foreach($obligations as $obligation)record_assessment_payment((int)$obligation['assessment_id'],(string)$obligation['amount'],'SYN-BATCH-'.$groupId.'-'.$obligation['assessment_id']);
batch_check(group_fully_paid($groupId),'Synthetic new batch payments settle only its assessments');
process_group_approval($groupId,'accounting',2,'approved','Synthetic batch accounting verification',(int)$accounting['employee_id']);
batch_check((int)paos_document($groupId)['current_version']===3,'Accounting approval generates independent PAOS V3');
foreach([['campus_director',3],['vpaa',4],['university_president',5]] as [$role,$step]){
    $actor=batch_actor($role);process_group_approval($groupId,$role,$step,'approved','Synthetic batch downstream test',(int)$actor['employee_id']);
    batch_check((int)paos_document($groupId)['current_version']===$step+1,$role.' approval remains compatible with independent batch');
}
batch_check(query('SELECT status FROM petition_groups WHERE group_id=?',[$groupId])->fetchColumn()==='approved','New batch completes the existing five-stage workflow');
$versions=query('SELECT * FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$document['paos_id']])->fetchAll();
batch_check(count($versions)===6,'New batch owns six PAOS revisions');
foreach($versions as $version){$path=paos_version_file($version);batch_check(is_file($path)&&hash_equals($version['sha256'],hash_file('sha256',$path)),'New PAOS V'.$version['version_no'].' PDF integrity');}
foreach($baseline['queries'] as $key=>$sql)batch_check(query($sql)->fetchAll()===$baseline['snapshot'][$key],'Historical '.$key.' unchanged after downstream workflow');
foreach($baseline['files'] as $path=>$hash)batch_check($hash!==null&&hash_equals($hash,hash_file('sha256',$path)),'Historical PAOS PDF unchanged after new workflow: '.basename($path));
batch_actor('superadmin');
db()->beginTransaction();
try{
    $next=manage_petition_batch(1,22,7,'create');
    batch_check($next!==$groupId&&(int)petition_open_batch($offering)['group_id']===$next,'After closure Super Admin can authorize a further independent batch');
    manage_petition_batch(1,22,7,'cancel_empty',$next);
    batch_check(query('SELECT status FROM petition_groups WHERE group_id=?',[$next])->fetchColumn()==='cancelled','Only unused batch cancelled without touching historical applications');
}finally{db()->rollBack();}
file_put_contents($task.'/workflow-results.json',json_encode(['checks'=>$checks,'batch'=>$groupId,'paos_id'=>$document['paos_id']],JSON_PRETTY_PRINT).PHP_EOL);
echo count($checks).' focused batch workflow checks passed.'.PHP_EOL;
