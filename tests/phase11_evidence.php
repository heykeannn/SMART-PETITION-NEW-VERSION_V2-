<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/paos.php';
set_exception_handler(function(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);});
if(env('APP_ENV')!=='test'||!preg_match('/^evsu_phase11_test_[a-f0-9]{10}$/D',env('DB_DATABASE'))||query('SELECT DATABASE()')->fetchColumn()!==env('DB_DATABASE'))throw new RuntimeException('Test identity required');
function evidence_check(bool $ok,string $name):void {if(!$ok)throw new RuntimeException($name);echo "PASS: $name\n";}
$dir=dirname(env('UPLOAD_DIR')).'/evidence';$summary=json_decode(file_get_contents($dir.'/snapshot-summary.json'),true);
foreach($summary['versions'] as $v){
 $file=$dir.'/regression-V'.$v['version'].'.pdf';
 evidence_check(hash_file('sha256',$file)===$v['sha256'],'Retained V'.$v['version'].' matches database hash');
 $text=shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
 evidence_check(str_contains($text,$summary['control'])&&str_contains($text,'EVSU-ACA-F-012')&&str_contains($text,'System Version '.$v['version']),'V'.$v['version'].' extracted form/control/version content');
 if($v['version']===6){
  foreach($summary['signatories'] as $name)evidence_check(str_contains($text,strtoupper($name)),'PDF contains synthetic signatory '.$name);
  evidence_check(substr_count($text,'Test Petitioner')===8 && str_contains($text,'4,149.11')&&str_contains($text,'518.63'),'Final PDF eight students and exact centavo allocation');
 }
}
$text=shell_exec('pdftotext -layout '.escapeshellarg($dir.'/final-paos.pdf').' -');
evidence_check(str_contains($text,'SYN 111')&&str_contains($text,'System Version 6')&&str_contains($text,'SYNTHETIC UNIVERSITY PRESIDENT'),'Browser-downloaded PDF subject/version/final signatory');
$admin=new PDO('mysql:unix_socket=/opt/lampp/var/mysql/mysql.sock;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$tables=['users','petition_groups','petition_group_members','group_assessments','fee_assessments','payments','petition_approvals','paos_documents','paos_document_versions','notifications','program_subject_identities'];
$stmt=$admin->prepare('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY,EXTRA FROM information_schema.columns WHERE table_schema=? AND table_name=? ORDER BY ORDINAL_POSITION');
foreach($tables as $table){
 $stmt->execute(['evsu_petition_system',$table]);$live=$stmt->fetchAll(PDO::FETCH_ASSOC);
 $stmt->execute([env('DB_DATABASE'),$table]);$test=$stmt->fetchAll(PDO::FETCH_ASSOC);
 evidence_check(count($live)>0&&$live===$test,'Production/test required schema columns match: '.$table);
}
$ledger=$admin->query('SELECT version FROM evsu_petition_system.schema_versions ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
echo 'SCHEMA_MARKERS: '.implode(',',$ledger)."\n";
file_put_contents($dir.'/schema-markers.json',json_encode($ledger));
