<?php
declare(strict_types=1);
$dsn = getenv('PAOS_TEST_DSN') ?: 'mysql:unix_socket=/opt/lampp/var/mysql/mysql.sock';
$user = getenv('PAOS_TEST_DB_USER') ?: '';
$password = getenv('PAOS_TEST_DB_PASS') ?: '';
$pdo = new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$database = 'evsu_paos_finance_test_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
$quotedDatabase = '`' . $database . '`';
$created = false;
try {
    $pdo->exec("CREATE DATABASE {$quotedDatabase} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $pdo->exec("USE {$quotedDatabase}");
    $pdo->exec('CREATE TABLE schema_versions (version INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec("CREATE TABLE group_assessments (
        group_assessment_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        group_id INT NOT NULL,
        faculty_id INT NOT NULL,
        rate_basis ENUM('hourly','fixed') NOT NULL,
        rate_amount DECIMAL(12,2) NOT NULL,
        teaching_hours DECIMAL(7,2) NOT NULL,
        total_amount DECIMAL(12,2) NOT NULL,
        student_count INT NOT NULL,
        status ENUM('draft','issued') NOT NULL DEFAULT 'draft',
        prepared_by INT NOT NULL,
        prepared_at DATETIME NOT NULL,
        published_by INT NULL,
        published_at DATETIME NULL,
        CONSTRAINT CONSTRAINT_1 CHECK (rate_amount > 0 AND teaching_hours > 0 AND total_amount > 0 AND student_count > 0)
    ) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO group_assessments (group_id,faculty_id,rate_basis,rate_amount,teaching_hours,total_amount,student_count,prepared_by,prepared_at) VALUES (1,1,'fixed','800.00','1.00','800.00',8,1,'2026-01-01 00:00:00')");

    $migration = file_get_contents(dirname(__DIR__) . '/assets/database/migrations/026_accounting_paos_subject_formula.sql');
    if (!is_string($migration)) throw new RuntimeException('Could not read Migration 026.');
    $migration = preg_replace('/^\s*--.*$/m','',$migration);
    foreach (preg_split('/;\s*(?:\r?\n|$)/',$migration) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $pdo->exec($statement);
    }
    if ((int)$pdo->query('SELECT version FROM schema_versions WHERE version=26')->fetchColumn() !== 26) throw new RuntimeException('Migration 026 did not record schema version 26.');
    $legacy = $pdo->query('SELECT rate_basis,rate_amount,teaching_hours,total_amount,student_count FROM group_assessments WHERE group_id=1')->fetch(PDO::FETCH_ASSOC);
    if ($legacy !== ['rate_basis'=>'fixed','rate_amount'=>'800.00','teaching_hours'=>'1.00','total_amount'=>'800.00','student_count'=>8]) {
        throw new RuntimeException('Migration 026 changed a historical fixed assessment row.');
    }
    $pdo->exec("INSERT INTO group_assessments (group_id,faculty_id,rate_basis,rate_amount,teaching_hours,curriculum_units,number_of_weeks,subject_type,subject_multiplier,unrounded_total,total_amount,student_count,prepared_by,prepared_at) VALUES (2,1,'hourly','200.44',NULL,'3.0',6,'LEC','1.15','4149.10800','4149.11',8,1,'2026-01-01 00:00:00')");
    $invalidRejected = false;
    try {
        $pdo->exec("INSERT INTO group_assessments (group_id,faculty_id,rate_basis,rate_amount,teaching_hours,curriculum_units,number_of_weeks,subject_type,subject_multiplier,unrounded_total,total_amount,student_count,prepared_by,prepared_at) VALUES (3,1,'hourly','200.44',NULL,'3.0',6,'LEC','1.20','4329.50400','4329.50',8,1,'2026-01-01 00:00:00')");
    } catch (PDOException) { $invalidRejected = true; }
    if (!$invalidRejected) throw new RuntimeException('The computation constraint accepted a multiplier inconsistent with subject type.');
    $partialRejected = false;
    try {
        $pdo->exec("INSERT INTO group_assessments (group_id,faculty_id,rate_basis,rate_amount,teaching_hours,curriculum_units,number_of_weeks,subject_type,subject_multiplier,unrounded_total,total_amount,student_count,prepared_by,prepared_at) VALUES (4,1,'hourly','200.44',NULL,'3.0',6,'LEC',NULL,'4149.10800','4149.11',8,1,'2026-01-01 00:00:00')");
    } catch (PDOException) { $partialRejected = true; }
    if (!$partialRejected) throw new RuntimeException('The computation constraint accepted an incomplete financial snapshot.');
    echo "PASS: isolated Migration 026 preserved legacy fixed data, accepted a valid LEC snapshot, and rejected an invalid multiplier and partial snapshot.\n";
} finally {
    if ($created) {
        $pdo->exec('USE `evsu_petition_system`');
        $pdo->exec("DROP DATABASE IF EXISTS {$quotedDatabase}");
    }
}
