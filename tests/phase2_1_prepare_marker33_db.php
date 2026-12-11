<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

// Create a disposable database at schema marker 33 (matching production state)
$database = 'evsu_phase21_final_acceptance_' . bin2hex(random_bytes(5));

// Use root for database creation (app user lacks CREATE DATABASE privilege)
$rootServer = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4',
    'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootServer->exec('DROP DATABASE IF EXISTS ' . $database);
$rootServer->exec('CREATE DATABASE ' . $database);

// Now connect as app user for the rest
$user = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
$pass = env('LOGIN_TEST_DB_PASSWORD', env('LOGIN_TEST_DB_USERNAME') !== '' ? '' : env('DB_PASSWORD'));
$server = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4',
    $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Load base schema without migration 034 tables
$schema = str_replace('evsu_petition_system', $database, (string)file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
// Remove migration 034 additions from schema to get marker 33 state
$schema = preg_replace('/-- Migration 034 tables.*?(?=--|$)/s', '', $schema);
$schema = preg_replace('/CREATE TABLE.*?instructor_rate_history.*?ENGINE=InnoDB[^;]+;/s', '', $schema);
$schema = preg_replace('/CREATE TABLE.*?petition_group_reference_sequences.*?ENGINE=InnoDB[^;]+;/s', '', $schema);
$schema = preg_replace('/INSERT IGNORE INTO.*?schema_versions.*?VALUES \(34\)/s', '', $schema);

foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $schema)) as $statement) {
    if (trim($statement) !== '') {
        try {
            $server->exec($statement);
        } catch (PDOException $e) {
            // Ignore errors from removing migration 034 additions
            if (strpos($e->getMessage(), 'instructor_rate_history') === false && 
                strpos($e->getMessage(), 'petition_group_reference_sequences') === false) {
                throw $e;
            }
        }
    }
}

// Apply migrations 030-033 only
$migrations = [
    '030_standalone_program_subject_identities.sql',
    '031_standalone_subject_requirement_review.sql',
    '032_petition_prerequisite_evidence.sql',
    '033_superadmin_prerequisite_configurations.sql',
];

foreach ($migrations as $migration) {
    $migrationContent = file_get_contents(dirname(__DIR__) . '/assets/database/migrations/' . $migration);
    $migrationContent = str_replace('evsu_petition_system', $database, $migrationContent);
    foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $migrationContent)) as $statement) {
        if (trim($statement) !== '') {
            $server->exec($statement);
        }
    }
}

// Insert schema marker 33
$server->exec('USE ' . $database);
$server->exec('INSERT IGNORE INTO schema_versions (version) VALUES (33)');

// Seed minimal test data
$server->exec("INSERT INTO departments (department_id,department_code,department_name) VALUES (1,'CCS','Computer Department')");
$server->exec("INSERT INTO programs (program_id,department_id,program_code,program_name) VALUES (1,1,'BSIT','BS Information Technology')");

$roles = [
    [1, 'superadmin', 'Super', 'Admin', null],
    [2, 'department_head', 'Department', 'Head', 1],
    [3, 'accounting', 'Test', 'Accountant', 1],
    [4, 'faculty', 'Test', 'Instructor', 1],
    [5, 'student', 'Test', 'Student', null],
];

$insertUser = $server->prepare("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (?,?,?,?,?)");
$insertEmployee = $server->prepare('INSERT INTO employees (employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,?,?,?,?)');
$insertStudent = $server->prepare('INSERT INTO students (student_id,user_id,student_number,first_name,last_name,program_id) VALUES (?,?,?,?,?,?)');

foreach ($roles as [$id, $role, $first, $last, $department]) {
    $insertUser->execute([$id, $role . '@example.test', $role, password_hash('TestPassword!123', PASSWORD_DEFAULT), $role]);
    if ($role === 'student') {
        $insertStudent->execute([$id, $id, 'STU-' . $id, $first, $last, 1]);
    } else {
        $insertEmployee->execute([$id, $id, 'EMP-' . $id, $first, $last, $department]);
    }
}

$server->exec("INSERT INTO faculty_profiles (faculty_id,academic_rank,hourly_rate,external_load_count) VALUES (4,'Instructor I',NULL,0)");
$server->exec("INSERT INTO semesters (semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (1,'2026-2027','1st Semester',1,'2026-01-01 00:00:00','2026-12-31 23:59:59')");

// Verify schema marker is 33
$stmt = $server->query('SELECT MAX(version) as max_version FROM schema_versions');
$result = $stmt->fetch(PDO::FETCH_ASSOC);
if ($result['max_version'] != 33) {
    echo "ERROR: Expected schema marker 33, got " . $result['max_version'] . "\n";
    exit(1);
}

echo $database, "\n";
