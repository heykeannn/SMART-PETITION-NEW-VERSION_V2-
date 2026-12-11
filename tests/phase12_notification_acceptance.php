<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/paos.php';
set_exception_handler(function(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);});
if(env('APP_ENV')!=='test'||!preg_match('/^evsu_phase11_test_[a-f0-9]{10}$/D',env('DB_DATABASE'))||query('SELECT DATABASE()')->fetchColumn()!==env('DB_DATABASE'))throw new RuntimeException('Isolated identity required');
function ncheck(bool $ok,string $name):void {if(!$ok)throw new RuntimeException($name);echo "PASS: $name\n";}
$dir=dirname(env('UPLOAD_DIR'));$fix=json_decode(file_get_contents($dir.'/browser.json'),true);$group=(int)$fix['regression_group'];$doc=paos_document($group);
putenv('PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION=1');
$rows=fn()=>query("SELECT user_id,petition_id,event_key FROM notifications WHERE group_id=? AND notification_type='paos_final_approval' ORDER BY user_id",[$group])->fetchAll();
$expected=query('SELECT s.user_id,p.petition_id FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id JOIN students s ON s.student_id=p.student_id WHERE gm.group_id=? ORDER BY s.user_id',[$group])->fetchAll();
$initial=$rows();
ncheck(count($initial)===8 && count(array_unique(array_column($initial,'user_id')))===8,'Exactly eight unique regression recipients');
ncheck(array_column($initial,'user_id')===array_column($expected,'user_id') && array_column($initial,'petition_id')===array_column($expected,'petition_id'),'Recipient set exactly matches group members; all nonmembers excluded');
foreach($initial as $r)ncheck($r['event_key']==='paos-v6-'.$doc['paos_id'].'-'.$r['user_id'],'Existing event key preserved for synthetic recipient '.$r['user_id']);
ncheck((int)query("SELECT COUNT(*) FROM notifications n JOIN students s USING(user_id) JOIN petition_group_members gm ON gm.student_id=s.student_id WHERE gm.group_id=? AND n.group_id=? AND n.notification_type='paos_final_approval'",[$fix['group'],$group])->fetchColumn()===0,'Unrelated browser-group member receives no regression-group notification');
paos_after_stage($group,5);
ncheck($rows()===$initial,'Existing finalization retry preserves exact notification set');
// Recovery and negative mutations are restricted to this disposable DB and rolled back.
db()->beginTransaction();
try {
 query('DELETE FROM notifications WHERE group_id=? AND event_key=?',[$group,$initial[0]['event_key']]);
 paos_after_stage($group,5);
 ncheck($rows()===$initial,'Existing finalization retry recovers one missing notification without duplicates');
} finally {db()->rollBack();}
foreach(['disabled','incomplete','invalid_status','bad_hash'] as $case){
 db()->beginTransaction();
 try {
  query("DELETE FROM notifications WHERE group_id=? AND notification_type='paos_final_approval'",[$group]);
  putenv('PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION='.($case==='disabled'?'0':'1'));
  if($case==='incomplete')query('UPDATE paos_documents SET current_version=5,current_stage=4 WHERE paos_id=?',[$doc['paos_id']]);
  if($case==='invalid_status')query("UPDATE paos_documents SET status='in_progress' WHERE paos_id=?",[$doc['paos_id']]);
  if($case==='bad_hash')query("UPDATE paos_document_versions SET sha256=? WHERE paos_id=? AND version_no=6",[str_repeat('0',64),$doc['paos_id']]);
  ncheck(paos_notify_finalized_students($group)===0 && count($rows())===0,$case.' prevents final notification creation');
  $actor=query('SELECT user_id,role,is_active FROM users WHERE user_id=?',[$expected[0]['user_id']])->fetch();
  ncheck(paos_student_final_document($actor,$group)===null,$case.' denies final document release');
 } finally {db()->rollBack();putenv('PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION=1');}
}
ncheck($rows()===$initial && paos_final_v6_verified(paos_document($group)),'Negative fixtures rolled back; final V6 and notifications preserved');
file_put_contents($dir.'/evidence/notification-recipients.json',json_encode(['group'=>$group,'expected_count'=>8,'actual_count'=>count($initial),'recipients'=>$initial],JSON_PRETTY_PRINT));
