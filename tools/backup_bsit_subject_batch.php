<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/config.php';

$database=env('DB_DATABASE','evsu_petition_system');
if (!preg_match('/^[A-Za-z0-9_]+$/D',$database)) throw new RuntimeException('Configured database name is invalid.');
$dumpBinary=env('MYSQLDUMP_BIN','/opt/lampp/bin/mysqldump');
if (!is_executable($dumpBinary)) throw new RuntimeException('mysqldump is unavailable; configure MYSQLDUMP_BIN.');
$host=env('DB_HOST','127.0.0.1'); $port=env('DB_PORT','3306'); $username=env('DB_USERNAME'); $password=env('DB_PASSWORD');
if ($username==='') throw new RuntimeException('Database configuration is incomplete.');
$stamp=gmdate('Ymd_His').'_'.bin2hex(random_bytes(4)); $path=sys_get_temp_dir().'/evsu_bsit_prebatch_'.$stamp.'.sql';
$defaults=sys_get_temp_dir().'/evsu_bsit_mysql_'.bin2hex(random_bytes(12)).'.cnf';
$escape=static fn(string $value):string=>str_replace(["\\","\""],["\\\\","\\\""],$value);
$contents="[client]\nuser=\"".$escape($username)."\"\npassword=\"".$escape($password)."\"\nhost=\"".$escape($host)."\"\nport=\"".$escape($port)."\"\n";
$oldUmask=umask(0077);
$defaultsHandle=@fopen($defaults,'xb');
if (!$defaultsHandle) { umask($oldUmask); throw new RuntimeException('Could not create temporary database client credentials.'); }
if (fwrite($defaultsHandle,$contents)!==strlen($contents)) { fclose($defaultsHandle); unlink($defaults); umask($oldUmask); throw new RuntimeException('Could not write temporary database client credentials.'); }
fclose($defaultsHandle);
chmod($defaults,0600);
$backupHandle=@fopen($path,'xb');
if (!$backupHandle) { unlink($defaults); umask($oldUmask); throw new RuntimeException('Could not create a private backup file.'); }
fclose($backupHandle); chmod($path,0600);
$verified=false;
try {
    $command=[$dumpBinary,'--defaults-extra-file='.$defaults,'--single-transaction','--routines','--triggers','--events','--databases',$database];
    $process=proc_open($command,[0=>['file','/dev/null','r'],1=>['file',$path,'w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start the database backup command.');
    $stderr=stream_get_contents($pipes[2],4096); fclose($pipes[2]);
    $status=proc_close($process);
    if ($status!==0) { @unlink($path); throw new RuntimeException('Database backup failed; no batch changes may proceed.'); }
    $bytes=file_get_contents($path,false,null,0,65536);
    if (!is_string($bytes) || !str_contains($bytes,'Current Database: `'.$database.'`') || filesize($path)<4096) {
        @unlink($path); throw new RuntimeException('Backup verification failed; the dump does not identify the configured database.');
    }
    chmod($path,0600);
    $verified=true;
    echo "Backup verified\nPath: {$path}\nSHA-256: ".hash_file('sha256',$path)."\n";
} finally { if (is_file($defaults)) unlink($defaults); if (!$verified && is_file($path)) unlink($path); umask($oldUmask); }
