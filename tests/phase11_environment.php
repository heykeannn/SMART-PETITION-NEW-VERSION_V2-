<?php
// CLI-only synthetic fixture provisioning and repeatable safety evidence.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
set_exception_handler(function(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);});
$root = dirname(__DIR__);
$admin = new PDO('mysql:unix_socket=/opt/lampp/var/mysql/mysql.sock;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function fingerprint(PDO $p, string $db): array {
    $out=[];
    foreach ($p->query("SHOW FULL TABLES FROM `$db`") as $t) {
        if ($t[1]!=='BASE TABLE') continue;
        $table=$t[0]; $hashes=[];
        foreach($p->query("SELECT * FROM `$db`.`$table`",PDO::FETCH_ASSOC) as $row) $hashes[]=hash('sha256',json_encode($row));
        sort($hashes); $out[$table]=hash('sha256',implode('', $hashes));
    }
    ksort($out); return $out;
}
$action=$argv[1]??'setup';
$dir=$argv[2]??'';
if($action==='cleanup') {
    if(!is_dir($dir)||!preg_match('#^/tmp/evsu-phase11-[A-Za-z0-9]+$#D',realpath($dir)))throw new RuntimeException('Invalid task directory');
    $env=json_decode(file_get_contents($dir.'/env.json'),true);
    $db=$env['DB_DATABASE'];$user=$env['DB_USERNAME'];
    if(!preg_match('/^evsu_phase11_test_[a-f0-9]{10}$/D',$db)||!preg_match('/^p11_[a-f0-9]{10}$/D',$user))throw new RuntimeException('Invalid disposable identity');
    if(json_decode(file_get_contents($dir.'/production-hashes.json'),true)!==fingerprint($admin,'evsu_petition_system'))throw new RuntimeException('Production changed; preserve evidence');
    $admin->exec("DROP DATABASE `$db`");
    $admin->exec('DROP USER '.$admin->quote($user)."@'127.0.0.1'");
    unlink($dir.'/env.json');unlink($dir.'/env.sh');
    echo "PASS: only session-created disposable database/account removed; runtime credentials deleted; private evidence retained\n";
    exit;
}
if($action==='verify') {
    $before=json_decode(file_get_contents($dir.'/production-hashes.json'),true);
    if($before!==fingerprint($admin,'evsu_petition_system')) throw new RuntimeException('Production full-row hashes changed');
    echo "PASS: every production table full-row hash unchanged\n"; exit;
}
if($action!=='setup' || !is_dir($dir) || !str_starts_with(realpath($dir),'/tmp/evsu-phase11-')) throw new RuntimeException('Use a fresh private phase11 directory');
$source='evsu_prereq_browser_20261203';
if((int)$admin->query("SELECT COUNT(*) FROM `$source`.users WHERE NOT (email LIKE '%example.test' OR username LIKE 'synthetic%')")->fetchColumn()) throw new RuntimeException('Non-synthetic source users');
file_put_contents($dir.'/production-hashes.json',json_encode(fingerprint($admin,'evsu_petition_system')));
$db='evsu_phase11_test_'.bin2hex(random_bytes(5)); $user='p11_'.bin2hex(random_bytes(5)); $password=bin2hex(random_bytes(24));
$admin->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$admin->exec("USE `$db`"); $admin->exec('SET FOREIGN_KEY_CHECKS=0');
foreach($admin->query("SHOW FULL TABLES FROM `$source`")->fetchAll() as $table) {
    if($table[1]!=='BASE TABLE') continue;
    $name=$table[0]; $ddl=$admin->query("SHOW CREATE TABLE `$source`.`$name`")->fetch()[1];
    $admin->exec($ddl);
    $cols=[];
    foreach($admin->query("SHOW COLUMNS FROM `$source`.`$name`") as $col) if(!str_contains($col['Extra'],'GENERATED')) $cols[]='`'.$col['Field'].'`';
    $columns=implode(',',$cols); $admin->exec("INSERT INTO `$db`.`$name` ($columns) SELECT $columns FROM `$source`.`$name`");
}
$admin->exec('SET FOREIGN_KEY_CHECKS=1');
$admin->exec('CREATE USER '.$admin->quote($user).'@\'127.0.0.1\' IDENTIFIED BY '.$admin->quote($password));
$admin->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON `$db`.* TO ".$admin->quote($user)."@'127.0.0.1'");
foreach(['uploads','sessions','tmp','evidence'] as $child) mkdir($dir.'/'.$child,0700);
$environment=['APP_ENV'=>'test','APP_KEY'=>bin2hex(random_bytes(32)),'APP_URL'=>'http://127.0.0.1:8111','DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306','DB_DATABASE'=>$db,'DB_USERNAME'=>$user,'DB_PASSWORD'=>$password,'UPLOAD_DIR'=>$dir.'/uploads','SESSION_SECURE'=>'0','PAOS_KEEP_TEST_DB'=>'1','PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION'=>'0','DIRECTOR_CAMPUS_SCOPE_MODE'=>'single_campus','DIRECTOR_CAMPUS_NAME'=>'SYNTHETIC TEST CAMPUS','SMTP_HOST'=>'127.0.0.1','SMTP_PORT'=>'8113','SMTP_ENCRYPTION'=>'','SMTP_USERNAME'=>'','SMTP_PASSWORD'=>'','SMTP_FROM_EMAIL'=>'sink@example.test','PETITION_OCR_ENGINE'=>'tesseract','PETITION_OCR_FALLBACK'=>'0'];
file_put_contents($dir.'/env.json',json_encode($environment));
$shell=''; foreach($environment as $k=>$v) $shell.='export '.$k.'='.escapeshellarg($v)."\n";
file_put_contents($dir.'/env.sh',$shell);chmod($dir.'/env.sh',0600);chmod($dir.'/env.json',0600);
$test=new PDO("mysql:host=127.0.0.1;dbname=$db",$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($test->query('SELECT DATABASE()')->fetchColumn()!==$db)throw new RuntimeException('Wrong target');
try{$test->query('SELECT COUNT(*) FROM evsu_petition_system.users');throw new RuntimeException('Production read unexpectedly allowed');}catch(PDOException $e){if($e->getCode()!=='42000')throw $e;}
echo "PASS: synthetic fixture copied to $db; restricted runtime account cannot access production\n";
