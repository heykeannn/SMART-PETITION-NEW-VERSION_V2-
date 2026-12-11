<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$database = 'evsu_phase2_groupref_' . bin2hex(random_bytes(6));
$checks = 0;
function ref_check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
    echo "PASS: $label\n";
}
function source_statements(string $sql): void {
    // PDO MySQL accepts a whole migration file, including string literals that
    // contain semicolons. Statement-by-statement splitting would corrupt them.
    db()->exec($sql);
}

try {
    $adminUser = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
    $adminPass = env('LOGIN_TEST_DB_PASSWORD', env('LOGIN_TEST_DB_USERNAME') !== '' ? '' : env('DB_PASSWORD'));
    $server = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4',
        $adminUser, $adminPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE ' . $database);
    putenv('DB_DATABASE=' . $database);
    putenv('DB_USERNAME=' . $adminUser);
    putenv('DB_PASSWORD=' . $adminPass);

    $schema = str_replace('evsu_petition_system', $database, (string)file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $schema)) as $statement) if (trim($statement) !== '') $server->exec($statement);
    $server->exec((string)file_get_contents(dirname(__DIR__) . '/assets/database/migrations/030_standalone_program_subject_identities.sql'));

    require_once dirname(__DIR__) . '/app/bootstrap.php';
    require_once dirname(__DIR__) . '/app/petitions.php';

    query("INSERT INTO departments (department_id,department_code,department_name) VALUES (1,'CCS','Computer Department')");
    query("INSERT INTO programs (program_id,department_id,program_code,program_name) VALUES (1,1,'BSIT','BS Information Technology')");
    query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (1,'superadmin@example.test','superadmin',?,'superadmin')", [password_hash('TestPassword!123', PASSWORD_DEFAULT)]);
    query("INSERT INTO employees (employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES (1,1,'EMP-1','Super','Admin',1)");
    query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (2,'accounting@example.test','accounting',?,'accounting')", [password_hash('TestPassword!123', PASSWORD_DEFAULT)]);
    query("INSERT INTO employees (employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES (2,2,'EMP-2','Test','Accountant',1)");
    query("INSERT INTO semesters (semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (1,'2026-2027','1st Semester',1,'2026-01-01 00:00:00','2026-12-31 23:59:59')");
    query("INSERT INTO subjects (subject_id,subject_code,subject_name,units,department_id) VALUES (1,'IT 101','Foundations of Computing',3,1)");
    query('INSERT INTO subject_programs (subject_id,program_id) VALUES (1,1)');
    query('INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (1,1,1,0,1)');
    query("INSERT INTO program_subject_identities (program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES (1,1,1,'IT 101','Foundations of Computing',3.0,3.0,0.0,'VERIFIED')");
    query('INSERT INTO program_subject_identity_offerings (program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (1,1,1,0,1)');

    // Historical references must survive every later generation path.
    query("INSERT INTO petition_groups (group_id,reference_no,subject_id,semester_id,status) VALUES (900,'EVSU-G-LEGACY0001',1,1,'cancelled')");
    query("INSERT INTO petition_groups (group_id,reference_no,subject_id,semester_id,status) VALUES (901,'PET-2026-0007',1,1,'cancelled')");

    // Running the additive migration seeds the counter from issued PET references.
    source_statements((string)file_get_contents(dirname(__DIR__) . '/assets/database/migrations/034_superadmin_rate_authority_and_group_references.sql'));
    source_statements((string)file_get_contents(dirname(__DIR__) . '/assets/database/migrations/034_superadmin_rate_authority_and_group_references.sql'));
    ref_check((int)query("SELECT last_value FROM petition_group_reference_sequences WHERE ref_year=2026")->fetchColumn() === 7,
        'Migration seeds the annual counter from an existing PET-2026-0007 reference and is idempotent');
    ref_check(next_petition_group_reference(2026) === 'PET-2026-0008', 'Next issued 2026 reference continues after the highest historical value');
    ref_check((string)query("SELECT reference_no FROM petition_groups WHERE group_id=900")->fetchColumn() === 'EVSU-G-LEGACY0001'
        && (string)query("SELECT reference_no FROM petition_groups WHERE group_id=901")->fetchColumn() === 'PET-2026-0007',
        'Historical legacy and PET references are preserved exactly');

    $year = (int)date('Y');
    $_SESSION = ['user_id' => 1, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
    $firstGroup = manage_petition_batch(1, 1, 1, 'create');
    $firstRef = (string)query('SELECT reference_no FROM petition_groups WHERE group_id=?', [$firstGroup])->fetchColumn();
    ref_check((bool)preg_match('/^PET-' . $year . '-[0-9]{4}$/D', $firstRef), 'Authorized batch creation issues a PET-YYYY-NNNN group reference');
    ref_check((int)query('SELECT group_id FROM petition_groups WHERE reference_no=?', [$firstRef])->fetchColumn() === $firstGroup,
        'The internal numeric group_id remains the primary identifier');
    $audit = json_decode((string)query("SELECT details FROM audit_logs WHERE action='petition_batch_created' AND entity_id=? ORDER BY audit_id DESC LIMIT 1", [$firstGroup])->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    ref_check(($audit['reference_no'] ?? null) === $firstRef, 'Group reference issuance is recorded in the audit log');

    $_SESSION = ['user_id' => 2, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
    try { manage_petition_batch(1, 1, 1, 'create'); ref_check(false, 'Accounting cannot create a petition batch'); }
    catch (DomainException $error) { ref_check(str_contains($error->getMessage(), 'Only Super Admin'), 'Accounting cannot create or issue a petition group reference'); }

    $_SESSION = ['user_id' => 1, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
    manage_petition_batch(1, 1, 1, 'cancel_empty', $firstGroup);
    $secondGroup = manage_petition_batch(1, 1, 1, 'create');
    $secondRef = (string)query('SELECT reference_no FROM petition_groups WHERE group_id=?', [$secondGroup])->fetchColumn();
    ref_check($secondRef !== $firstRef && (int)substr($secondRef, -4) > (int)substr($firstRef, -4),
        'A cancelled issued reference is never recycled for the next batch');
    ref_check((string)query('SELECT reference_no FROM petition_groups WHERE group_id=?', [$firstGroup])->fetchColumn() === $firstRef,
        'The cancelled batch keeps its original reference');

    // Concurrent sequence allocation must produce unique, gap-free references.
    $concurrentYear = 2031;
    $processes = [];
    for ($i = 0; $i < 12; $i++) {
        $process = proc_open([PHP_BINARY, __DIR__ . '/phase2_reference_worker.php', (string)$concurrentYear],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__));
        if (!is_resource($process)) throw new RuntimeException('Could not start concurrency worker.');
        $processes[] = [$process, $pipes];
    }
    $references = [];
    foreach ($processes as [$process, $pipes]) {
        fclose($pipes[0]);
        $out = trim((string)stream_get_contents($pipes[1]));
        $err = trim((string)stream_get_contents($pipes[2]));
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || $err !== '') throw new RuntimeException('Concurrency worker failed: ' . $err);
        $references[] = $out;
    }
    sort($references);
    $expected = [];
    for ($i = 1; $i <= 12; $i++) $expected[] = sprintf('PET-%04d-%04d', $concurrentYear, $i);
    ref_check($references === $expected, 'Twelve concurrent generators return unique, gap-free PET references');
    ref_check((int)query('SELECT last_value FROM petition_group_reference_sequences WHERE ref_year=?', [$concurrentYear])->fetchColumn() === 12,
        'Concurrent allocation advances the annual counter exactly once per issued reference');

    query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (10,'student@example.test','student',?,'student')", [password_hash('TestPassword!123', PASSWORD_DEFAULT)]);
    query("INSERT INTO students (student_id,user_id,student_number,first_name,last_name,program_id,year_level) VALUES (10,10,'STU-10','Test','Petitioner',1,1)");
    query("INSERT INTO student_term_enrollments (student_id,semester_id,verified_at,status) VALUES (10,1,UTC_TIMESTAMP(),'enrolled')");
    query("INSERT INTO petitions (petition_id,reference_no,group_id,student_id,subject_id,program_subject_identity_id,semester_id,declared_grade,reason,status) VALUES (10,'EVSU-P-STUDENT10',?,10,1,1,1,'5.00','Test','pending')", [$secondGroup]);
    query('INSERT INTO petition_group_members (group_id,student_id,petition_id) VALUES (?,10,10)', [$secondGroup]);

    $studentRows = student_petitions(10);
    ref_check(count($studentRows) === 1 && $studentRows[0]['group_reference_no'] === $secondRef && $studentRows[0]['reference_no'] === 'EVSU-P-STUDENT10',
        'Student view exposes the group reference separately from the individual petition reference');
    ref_check(student_petitions(999) === [], 'Student group references remain scoped to the authenticated student');
    $departmentRows = department_groups(1);
    $departmentRefs = array_column($departmentRows, 'reference_no');
    ref_check(in_array($secondRef, $departmentRefs, true), 'Department-scoped employee view can read the group reference');
} catch (Throwable $error) {
    echo 'FAIL: ' . $error->getMessage() . "\n";
    exit(1);
} finally {
    if (isset($server)) {
        db(true);
        $server->exec('DROP DATABASE IF EXISTS ' . $database);
    }
}
