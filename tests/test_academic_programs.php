<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
$name = 'evsu_program_test_' . bin2hex(random_bytes(6));
$user = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
$pass = env('LOGIN_TEST_DB_PASSWORD', $user === env('DB_USERNAME') ? env('DB_PASSWORD') : '');
$pdo = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306'), $user, $pass, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$created = false;
function catalog_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS: ' . $label . PHP_EOL;
}
function migrate_catalog(bool $success = true): void {
    $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/tools/migrate_academic_programs.php', '--force'], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    catalog_check(($status === 0) === $success, 'Migration ' . ($success ? 'succeeded' : 'rejected conflict') . ($status && $success ? ': ' . $err . $out : ''));
}
try {
    $pdo->exec('CREATE DATABASE `' . $name . '`'); $created = true;
    $schema = str_replace('evsu_petition_system', $name, file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    $pdo->exec($schema);
    foreach (['DB_DATABASE'=>$name,'DB_USERNAME'=>$user,'DB_PASSWORD'=>$pass,'MIGRATE_DB_USERNAME'=>$user,'MIGRATE_DB_PASSWORD'=>$pass] as $key=>$value) putenv($key . '=' . $value);
    migrate_catalog();
    catalog_check((int)$pdo->query('SELECT COUNT(*) FROM programs')->fetchColumn() === 35, 'Fresh database receives all 35 programs without demo departments');
    catalog_check((int)$pdo->query('SELECT COUNT(DISTINCT category) FROM programs')->fetchColumn() === 6, 'Six academic categories');
    $pdo->exec("UPDATE programs SET is_active=0 WHERE program_code='BSCE'");
    $before = $pdo->query('SELECT * FROM programs ORDER BY program_id')->fetchAll();
    migrate_catalog();
    catalog_check($before === $pdo->query('SELECT * FROM programs ORDER BY program_id')->fetchAll(), 'Rerun preserves IDs, departments and inactive status without duplicates');
    $id = $pdo->query("SELECT program_id FROM programs WHERE program_code='BSIT'")->fetchColumn();
    $pdo->exec("INSERT INTO users(email,role) VALUES ('fixture@example.test','student')");
    $uid = $pdo->lastInsertId();
    $pdo->exec("INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES ($uid,'FIXTURE','Test','Student',$id,1)");
    $pdo->exec("UPDATE programs SET program_code='DEMO-BSIT',program_name='Demo Bachelor of Science in Information Technology' WHERE program_id=$id");
    $students = $pdo->query('SELECT * FROM students')->fetchAll();
    migrate_catalog();
    catalog_check($students === $pdo->query('SELECT * FROM students')->fetchAll() && $id == $pdo->query("SELECT program_id FROM programs WHERE program_code='BSIT'")->fetchColumn(), 'Demo conversion preserves referenced program ID and students');
    $pdo->exec("INSERT INTO programs(department_id,program_code,program_name) SELECT department_id,'DEMO-BSIT','Demo Bachelor of Science in Information Technology' FROM programs WHERE program_id=$id");
    $before = $pdo->query('SELECT * FROM programs ORDER BY program_id')->fetchAll();
    migrate_catalog(false);
    catalog_check($before === $pdo->query('SELECT * FROM programs ORDER BY program_id')->fetchAll(), 'Conflicting demo record is left untouched');
} finally {
    if ($created) $pdo->exec('DROP DATABASE `' . $name . '`');
}
