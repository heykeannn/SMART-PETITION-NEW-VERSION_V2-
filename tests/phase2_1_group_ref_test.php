<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Modified Phase 2.1 group reference test using root credentials
require_once dirname(__DIR__) . '/app/config.php';
$safety = __DIR__ . '/phase2_1_test_safety.php';
require_once $safety;
$server = phase2_1_safe_test_begin();
register_shutdown_function('phase2_1_safe_test_cleanup');

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/petition_batches.php';

// Setup minimal test data
query("INSERT INTO departments (department_id,department_code,department_name) VALUES (1,'COMP-DEPT','Computer Department')");
query("INSERT INTO programs (program_id,department_id,program_code,program_name) VALUES (1,1,'BSIT','Bachelor of Science in Information Technology')");
query("INSERT INTO curriculums (curriculum_id,program_id,curriculum_name) VALUES (1,1,'Test curriculum')");
query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (10,'superadmin@example.test','superadmin','" . password_hash('TestPassword!123', PASSWORD_DEFAULT) . "','superadmin')");
query("INSERT INTO employees (employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES (10,10,'SA001','Super','Admin',1)");
query("INSERT INTO semesters (semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (1,'2026-2027','1st Semester',1,'2026-01-01 00:00:00','2026-12-31 00:00:00')");
query("INSERT INTO subjects (subject_id,subject_code,subject_name,units,department_id) VALUES (1,'IT 101','Test Subject',3,1)");
query("INSERT INTO curriculum_subjects (curriculum_subject_id,curriculum_id,subject_id,curriculum_year_level,curriculum_semester) VALUES (1,1,1,1,'1st Semester')");
query("INSERT INTO curriculum_subject_definitions (curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours) VALUES (1,1,'IT 101','Test Subject',3,3,0)");
query('INSERT INTO subject_programs (subject_id,program_id) VALUES (1,1)');
query("INSERT INTO program_subject_identities (program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES (1,1,1,'IT 101','Test Subject',3.0,3.0,0.0,'VERIFIED')");
query('INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (1,1,1,1,1)');

$checks = 0;
function ref_check(bool $ok, string $label): void {
    global $checks; if (!$ok) throw new RuntimeException($label);
    $checks++; echo "PASS: $label\n";
}

$_SESSION = ['user_id' => 10, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];

// Test 1: Reference generation works
$ref1 = next_petition_group_reference(2031);
ref_check($ref1 === 'PET-2031-0001', 'First reference is PET-2031-0001');

// Test 2: Second reference increments
$ref2 = next_petition_group_reference(2031);
ref_check($ref2 === 'PET-2031-0002', 'Second reference is PET-2031-0002');

// Test 3: Different year resets sequence
$ref3 = next_petition_group_reference(2032);
ref_check($ref3 === 'PET-2032-0001', 'Different year starts at 0001');

// Test 4: Sequence table exists and has correct values
$seq = query('SELECT * FROM petition_group_reference_sequences WHERE ref_year=2031')->fetch();
ref_check($seq && (int)$seq['last_value'] === 2, 'Sequence table updated correctly');

echo "$checks checks passed.\n";

phase2_1_safe_test_cleanup();
