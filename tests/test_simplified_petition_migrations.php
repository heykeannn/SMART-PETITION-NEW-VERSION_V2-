<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Configure SIMPLIFIED_TEST_DSN/DB_USER/DB_PASS with an account allowed to
// create and drop the test schema. Never point this test at the active schema.
require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/petition_grade_record.php';
$dsn=getenv('SIMPLIFIED_TEST_DSN')?:'mysql:unix_socket=/opt/lampp/var/mysql/mysql.sock';
$username=getenv('SIMPLIFIED_TEST_DB_USER')?:'';
$password=getenv('SIMPLIFIED_TEST_DB_PASS')?:'';
$server=new PDO($dsn,$username,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='evsu_simplified_workflow_test_'.bin2hex(random_bytes(6));
$created=false;$checks=0;
function check_simplified(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;echo "PASS: {$message}\n";}
function migration_statements(string $path):array{$sql=(string)file_get_contents($path);$sql=preg_replace('/^--.*$/m','',$sql);return array_values(array_filter(array_map('trim',explode(';',$sql)),static fn(string $statement):bool=>$statement!==''));}
try{
    $server->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;
    $pdo=new PDO($dsn.';dbname='.$database.';charset=utf8mb4',$username,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $base=[
        'CREATE TABLE schema_versions(version INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE petitions(petition_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,declared_grade VARCHAR(10) NOT NULL) ENGINE=InnoDB',
        'CREATE TABLE petition_documents(document_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE academic_proofs(proof_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE program_subject_identities(program_subject_identity_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE curriculum_subjects(curriculum_subject_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB',
    ];
    foreach($base as $sql)$pdo->exec($sql);
    foreach(migration_statements(dirname(__DIR__).'/assets/database/migrations/027_optional_petition_declared_grade.sql') as $sql)$pdo->exec($sql);
    foreach(migration_statements(dirname(__DIR__).'/assets/database/migrations/032_petition_prerequisite_evidence.sql') as $sql)$pdo->exec($sql);
    check_simplified($pdo->query("SELECT IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='petitions' AND column_name='declared_grade'")->fetchColumn()==='YES','Migration 027 permits a truthful NULL declared grade');
    check_simplified((int)$pdo->query('SELECT COUNT(*) FROM schema_versions WHERE version IN (27,32)')->fetchColumn()===2,'Isolated schema records migration versions 027 and 032');
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO petitions(declared_grade) VALUES(NULL)");$petition=(int)$pdo->lastInsertId();
    $pdo->exec('INSERT INTO petition_documents () VALUES ()');$document=(int)$pdo->lastInsertId();
    $pdo->exec('INSERT INTO academic_proofs () VALUES ()');$proof=(int)$pdo->lastInsertId();
    $pdo->exec('INSERT INTO program_subject_identities () VALUES ()');$identity=(int)$pdo->lastInsertId();
    $insert=$pdo->prepare('INSERT INTO petition_prerequisite_evidence(petition_id,proof_id,program_subject_identity_id) VALUES(?,?,?)');$insert->execute([$petition,$proof,$identity]);
    $claim=$pdo->prepare('INSERT INTO petition_document_ocr_claims(document_id,extracted_json) VALUES(?,?)');$claim->execute([$document,json_encode(['grade'=>'5.0','review'=>'pending'],JSON_THROW_ON_ERROR)]);
    check_simplified((int)$pdo->query('SELECT COUNT(*) FROM petition_prerequisite_evidence')->fetchColumn()===1,'A prerequisite proof links to its petition and exact identity');
    $pdo->exec("INSERT INTO petitions(declared_grade) VALUES(NULL)");$secondPetition=(int)$pdo->lastInsertId();
    $insert->execute([$secondPetition,$proof,$identity]);
    check_simplified((int)$pdo->query('SELECT COUNT(*) FROM petition_prerequisite_evidence WHERE proof_id='.$proof)->fetchColumn()===2,'One previously verified proof can be reused without a duplicate upload');
    check_simplified((int)$pdo->query('SELECT COUNT(*) FROM petition_document_ocr_claims WHERE JSON_EXTRACT(extracted_json,\'$.grade\')=\'5.0\'')->fetchColumn()===1,'Target OCR summary persists as a preliminary claim');
    $pdo->rollBack();
    check_simplified((int)$pdo->query('SELECT COUNT(*) FROM petitions')->fetchColumn()===0&&(int)$pdo->query('SELECT COUNT(*) FROM academic_proofs')->fetchColumn()===0,'Petition and evidence records roll back together');
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO petitions(declared_grade) VALUES(NULL)");$petition=(int)$pdo->lastInsertId();
    $pdo->exec('INSERT INTO academic_proofs () VALUES ()');$proof=(int)$pdo->lastInsertId();
    try{$pdo->exec("INSERT INTO petition_prerequisite_evidence(petition_id,proof_id) VALUES({$petition},{$proof})");throw new RuntimeException('An evidence row without exactly one subject identity was accepted.');}
    catch(PDOException){check_simplified(true,'Evidence association rejects missing exact subject identity');}
    $pdo->rollBack();
    foreach([
        ['5.0','target','failed_target'],['2.0','target','blocked_passing'],['INC','target','blocked_incomplete'],['4.0','target','unresolved'],
        ['1.0','prerequisite','passed'],['3.0','prerequisite','passed'],['3.1','prerequisite','unresolved'],['5.0','prerequisite','failed'],['INC','prerequisite','incomplete']
    ] as [$grade,$purpose,$expected]){
        check_simplified(petition_grade_preliminary_result($grade,$purpose)['state']===$expected,"{$purpose} grade {$grade} maps to {$expected}");
    }
}finally{if($created)$server->exec("DROP DATABASE `{$database}`");}
echo "{$checks} isolated workflow checks passed; temporary schema removed.\n";
