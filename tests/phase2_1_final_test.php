<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Modified Phase 2.1 test that uses external database instead of creating one
require_once dirname(__DIR__) . '/app/config.php';
$safety = __DIR__ . '/phase2_1_test_safety.php';
require_once $safety;
$server = phase2_1_safe_test_begin();
register_shutdown_function('phase2_1_safe_test_cleanup');

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/instructor_rates.php';

// Setup test data
query("INSERT INTO departments (department_id,department_code,department_name) VALUES (1,'COMP-DEPT','Computer Department')");
query("INSERT INTO programs (program_id,department_id,program_code,program_name) VALUES (1,1,'BSIT','Bachelor of Science in Information Technology')");
query("INSERT INTO curriculums (curriculum_id,program_id,curriculum_name) VALUES (1,1,'Rate test curriculum')");
foreach ([[10, 'accounting', 'Accounting', 'ACT'], [11, 'department_head', 'Department', 'DH'], [12, 'superadmin', 'Admin', 'SA']] as [$id, $role, $last, $number]) {
    query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (?,?,?,?,'{$role}')", [$id, $role . '@example.test', $role, password_hash('TestPassword!123', PASSWORD_DEFAULT)]);
    query("INSERT INTO employees (employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,?,'Test',?,1)", [$id, $id, $number, $last]);
}
foreach ([20, 21] as $id) {
    query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (?,?,?,?,'faculty')", [$id, 'faculty' . $id . '@example.test', 'faculty' . $id, password_hash('TestPassword!123', PASSWORD_DEFAULT)]);
    query("INSERT INTO employees (employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,?,'Faculty',?,1)", [$id, $id, 'FAC' . $id, (string)$id]);
    query('INSERT INTO faculty_profiles (faculty_id,academic_rank,hourly_rate,external_load_count) VALUES (?,?,NULL,0)', [$id, 'Instructor I']);
}
query("INSERT INTO users (user_id,email,username,role) VALUES (13,'student@example.test','student','student')");
query("INSERT INTO students (student_id,user_id,student_number,first_name,last_name,program_id,year_level) VALUES (13,13,'STU1','Test','Student',1,1)");
query("INSERT INTO semesters (semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (1,'2026-2027','1st Semester',1,'2026-01-01 00:00:00','2026-12-31 00:00:00')");
query("INSERT INTO subjects (subject_id,subject_code,subject_name,units,department_id) VALUES (1,'IT 101','Test Subject',3,1)");
query("INSERT INTO curriculum_subjects (curriculum_subject_id,curriculum_id,subject_id,curriculum_year_level,curriculum_semester) VALUES (1,1,1,1,'1st Semester')");
query("INSERT INTO curriculum_subject_definitions (curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours) VALUES (1,1,'IT 101','Test Subject',3,3,0)");
query('INSERT INTO subject_programs (subject_id,program_id) VALUES (1,1)');
query("INSERT INTO program_subject_identities (program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES (1,1,1,'IT 101','Test Subject',3.0,3.0,0.0,'VERIFIED')");
query('INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (1,1,1,1,1)');
query("INSERT INTO petition_groups (group_id,reference_no,subject_id,program_subject_identity_id,semester_id,status) VALUES (1,'RATE-TEST-G1',1,1,1,'under_review')");
query('UPDATE petition_groups SET curriculum_subject_id=1 WHERE group_id=1');
query('INSERT INTO student_term_enrollments (student_id,semester_id,verified_at,status) VALUES (13,1,UTC_TIMESTAMP(),\'enrolled\')');
query("INSERT INTO petitions (petition_id,reference_no,group_id,student_id,subject_id,program_subject_identity_id,semester_id,declared_grade,reason,status) VALUES (1,'RATE-TEST-P1',1,13,1,1,1,'5.00','Test','approved')");
query('INSERT INTO petition_group_members (group_id,student_id,petition_id) VALUES (1,13,1)');
$_SESSION = ['user_id' => 11, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
assign_group_instructor(1, 20);
query("INSERT INTO petition_approvals (group_id,sequence_no,approval_role,approver_id,status,acted_at) VALUES (1,1,'department_head',11,'approved',UTC_TIMESTAMP())");

$checks = 0;
function rate_check(bool $ok, string $label): void {
    global $checks; if (!$ok) throw new RuntimeException($label);
    $checks++; echo "PASS: $label\n";
}
function rate_value(int $facultyId): ?string {
    $value = query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?', [$facultyId])->fetchColumn();
    return $value === false ? null : ($value === null ? null : (string)$value);
}

rate_check(rate_value(20) === null, 'New instructor rate is Not Set until Accounting configures it');

$validPost = ['csrf' => 'test-csrf', 'action' => 'save_rate', 'faculty_id' => '20', 'hourly_rate' => '450.25', 'reason' => 'Initial rate review'];
$_SESSION = ['user_id' => 12, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
$_POST = $validPost;
$_SERVER['REQUEST_METHOD'] = 'POST';
try {
    save_instructor_rate(20, '450.25', 'Initial rate review');
    rate_check(rate_value(20) === '450.25', 'Initial rate persisted as authoritative profile value');
    $audit = json_decode((string)query("SELECT details FROM audit_logs WHERE action='instructor_rate_updated' ORDER BY audit_id DESC LIMIT 1")->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    rate_check($audit['previous_rate'] === null && $audit['new_rate'] === '450.25' && $audit['authority'] === 'superadmin' && $audit['reason'] === 'Initial rate review', 'Rate change audited with previous/new values, reason, and authority');
    $history = query('SELECT * FROM instructor_rate_history ORDER BY rate_history_id')->fetchAll();
    rate_check(count($history) === 1 && $history[0]['previous_rate'] === null && $history[0]['new_rate'] === '450.25'
        && (int)$history[0]['actor_user_id'] === 12 && $history[0]['reason'] === 'Initial rate review', 'Immutable rate history stores previous/new rate, actor, and reason');
} catch (Throwable $error) {
    throw new RuntimeException('Rate save failed: ' . $error->getMessage());
}

echo "$checks checks passed.\n";

phase2_1_safe_test_cleanup();
