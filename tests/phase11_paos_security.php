<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/paos.php';
require dirname(__DIR__).'/app/instructor_rates.php';
set_exception_handler(function(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);});
if(env('APP_ENV')!=='test'||!preg_match('/^evsu_phase11_test_[a-f0-9]{10}$/D',env('DB_DATABASE'))||query('SELECT DATABASE()')->fetchColumn()!==env('DB_DATABASE'))throw new RuntimeException('Isolated identity required');
function verify11(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
$dir=dirname(env('UPLOAD_DIR')); $fix=json_decode(file_get_contents($dir.'/browser.json'),true);
$group=$fix['regression_group'];$doc=paos_document($group);
$versions=query('SELECT * FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$doc['paos_id']])->fetchAll();
$final=json_decode($versions[5]['data_snapshot'],true);
verify11(count($versions)===6 && paos_final_v6_verified($doc),'Final V6 stage/payment/file predicate');
foreach(PETITION_WORKFLOW as $role){
 $name=query("SELECT CONCAT(e.first_name,' ',e.last_name) FROM petition_approvals a JOIN employees e ON e.employee_id=a.approver_id WHERE a.group_id=? AND a.approval_role=?",[$group,$role])->fetchColumn();
 verify11($name===$final['signatories'][$role],$role.' snapshot signatory matches authorized approval source');
}
$a=query('SELECT * FROM group_assessments WHERE group_id=?',[$group])->fetch();
$actor=query("SELECT user_id,auth_version FROM users WHERE role='superadmin' AND is_active=1 LIMIT 1")->fetch();
$_SESSION=['user_id'=>$actor['user_id'],'auth_version'=>$actor['auth_version'],'last_seen'=>time()];
$old=query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?',[$a['faculty_id']])->fetchColumn();
try{
 save_instructor_rate((int)$a['faculty_id'],'300.00');
 verify11(query('SELECT * FROM group_assessments WHERE group_id=?',[$group])->fetch()===$a,'Published assessment immutable after rate change');
 verify11(query('SELECT data_snapshot FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$doc['paos_id']])->fetchAll(PDO::FETCH_COLUMN)===array_column($versions,'data_snapshot'),'All six historical snapshots unchanged after rate change');
}finally{save_instructor_rate((int)$a['faculty_id'],(string)$old);}
foreach(array_slice($versions,1) as $v){
 $s=json_decode($v['data_snapshot'],true);$actual=$s['finance'];$expected=$final['finance'];
 // V2 is publication, V3 adds the Accounting approval timestamp. Money must not change.
 unset($actual['approved_at'],$expected['approved_at']);
 verify11($actual===$expected,'V'.$v['version_no'].' immutable financial values and publication snapshot');
}
verify11(json_decode($versions[1]['data_snapshot'],true)['finance']['approved_at']===null && !empty($final['finance']['approved_at']),'Approval timestamp added only after Accounting approval');
$member=query('SELECT u.user_id,u.role,u.is_active FROM users u JOIN students s USING(user_id) JOIN petition_group_members gm USING(student_id) WHERE gm.group_id=? LIMIT 1',[$group])->fetch();
putenv('PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION=0');
verify11(paos_student_final_document($member,$group)===null,'Distribution disabled denies member');
verify11(paos_notify_finalized_students($group)===0,'Distribution disabled creates no notifications');
putenv('PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION=1');
verify11(paos_student_final_document($member,$group)!==null,'Test-only distribution allows eligible member');
$created=paos_notify_finalized_students($group);verify11($created===8,'Eight eligible members receive isolated inbox notifications');
verify11(paos_notify_finalized_students($group)===0,'Notification retry creates no duplicates');
$path=paos_version_file($versions[5]);$bytes=file_get_contents($path);
try{
 file_put_contents($path,$bytes."\nSYNTHETIC CORRUPTION TEST\n");
 $denied=false;try{paos_version_file($versions[5]);}catch(RuntimeException $e){$denied=str_contains($e->getMessage(),'integrity');}
 verify11($denied && !paos_final_v6_verified($doc) && paos_student_final_document($member,$group)===null,'Corrupted hash denies file verification and student release');
}finally{file_put_contents($path,$bytes);}
verify11(hash_file('sha256',$path)===$versions[5]['sha256'],'Synthetic file restored byte-identically after corruption test');
$invalid=$versions[5];$invalid['file_key']='../escape.pdf';
$denied=false;try{paos_version_file($invalid);}catch(RuntimeException){$denied=true;}verify11($denied,'Invalid file reference rejected');
putenv('PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION=0');
foreach([1,2,3,4,5] as $step)paos_after_stage($group,$step);
verify11((int)query('SELECT COUNT(*) FROM paos_document_versions WHERE paos_id=?',[$doc['paos_id']])->fetchColumn()===6,'Repeated generation preserves exactly six revisions');
foreach($versions as $v){$path=paos_version_file($v);copy($path,$dir.'/evidence/regression-V'.$v['version_no'].'.pdf');}
file_put_contents($dir.'/evidence/snapshot-summary.json',json_encode(['control'=>$doc['control_no'],'finance'=>$final['finance'],'signatories'=>$final['signatories'],'versions'=>array_map(fn($v)=>['version'=>$v['version_no'],'sha256'=>$v['sha256']],$versions)],JSON_PRETTY_PRINT));
require dirname(__DIR__).'/app/mail.php';
send_otp('synthetic-sink@example.test','000000','login');
verify11(is_file($dir.'/evidence/mail-sink.log')&&str_contains(file_get_contents($dir.'/evidence/mail-sink.log'),'synthetic-sink@example.test'),'Synthetic email captured in no-relay loopback sink');
