<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$database = 'evsu_phase11_test_' . bin2hex(random_bytes(5));
$user = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
$pass = env('LOGIN_TEST_DB_PASSWORD', env('LOGIN_TEST_DB_USERNAME') !== '' ? '' : env('DB_PASSWORD'));
$server = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4',
    $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('CREATE DATABASE ' . $database);
$schema = str_replace('evsu_petition_system', $database, (string)file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $schema)) as $statement) if (trim($statement) !== '') $server->exec($statement);
foreach (['030_standalone_program_subject_identities.sql', '031_standalone_subject_requirement_review.sql', '032_petition_prerequisite_evidence.sql', '033_superadmin_prerequisite_configurations.sql'] as $migration) {
    $server->exec((string)file_get_contents(dirname(__DIR__) . '/assets/database/migrations/' . $migration));
}

$server->exec('USE ' . $database);
$server->exec("INSERT INTO departments (department_id,department_code,department_name) VALUES (1,'CCS','Computer Department')");
$server->exec("INSERT INTO programs (program_id,department_id,program_code,program_name) VALUES (1,1,'BSIT','BS Information Technology')");
$roles = [
    [1, 'superadmin', 'Super', 'Admin', null],
    [2, 'department_head', 'Department', 'Head', 1],
    [3, 'accounting', 'Test', 'Accountant', 1],
    [4, 'campus_director', 'Campus', 'Director', 1],
    [5, 'vpaa', 'Vice', 'President', 1],
    [6, 'university_president', 'University', 'President', 1],
    [7, 'faculty', 'Test', 'Instructor', 1],
];
$insertUser = $server->prepare("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (?,?,?,?,?)");
$insertEmployee = $server->prepare('INSERT INTO employees (employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,?,?,?,?)');
foreach ($roles as [$id, $role, $first, $last, $department]) {
    $insertUser->execute([$id, $role . '@example.test', $role, password_hash('TestPassword!123', PASSWORD_DEFAULT), $role]);
    $insertEmployee->execute([$id, $id, 'EMP-' . $id, $first, $last, $department]);
}
$server->exec("INSERT INTO faculty_profiles (faculty_id,academic_rank,hourly_rate,external_load_count) VALUES (7,'Instructor I',NULL,0)");
$server->exec("INSERT INTO semesters (semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (1,'2026-2027','1st Semester',1,'2026-01-01 00:00:00','2026-12-31 23:59:59')");
echo $database, "\n";
