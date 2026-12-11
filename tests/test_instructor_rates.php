<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

if (($argv[1] ?? '') === 'request') {
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $_SESSION = ['user_id' => (int)$input['actor'], 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
    $_SERVER['REQUEST_METHOD'] = $input['method'];
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_POST = $input['post']; $_GET = $input['get'] ?? [];
    register_shutdown_function(static function (): void {
        echo "\nRESULT:" . json_encode(['flash' => $_SESSION['flash'] ?? '', 'status' => http_response_code()]);
    });
    require dirname(__DIR__) . '/' . $input['target'];
    exit;
}
function rate_request(int $actor, array $post = [], string $target = 'accounting/accounting_dashboard.php', string $method = 'POST', array $get = []): string {
    $process = proc_open([PHP_BINARY, __FILE__, 'request'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    fwrite($pipes[0], json_encode(compact('actor', 'post', 'target', 'method', 'get'))); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || $err !== '') throw new RuntimeException('Request failed: ' . $err);
    return $out;
}
$checks = 0;
function rate_check(bool $ok, string $label): void {
    global $checks; if (!$ok) throw new RuntimeException($label);
    $checks++; echo "PASS: $label\n";
}
function rate_value(int $facultyId): ?string {
    $value = query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?', [$facultyId])->fetchColumn();
    return $value === false ? null : ($value === null ? null : (string)$value);
}
function accounting_session(): array {
    return ['user_id' => 10, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
}

$database = 'evsu_rates_test_' . bin2hex(random_bytes(6));
try {
    $username = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
    $password = env('LOGIN_TEST_DB_PASSWORD', env('LOGIN_TEST_DB_USERNAME') !== '' ? '' : env('DB_PASSWORD'));
    $server = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4', $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE ' . $database);
    putenv('DB_DATABASE=' . $database); putenv('DB_USERNAME=' . $username); putenv('DB_PASSWORD=' . $password);
    $schema = str_replace('evsu_petition_system', $database, (string)file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $schema)) as $statement) if (trim($statement) !== '') $server->exec($statement);
    // The canonical dump predates the standalone exact-identity columns used by
    // the authoritative Accounting computation. Apply the additive migration.
    $server->exec((string)file_get_contents(dirname(__DIR__) . '/assets/database/migrations/030_standalone_program_subject_identities.sql'));

    require_once dirname(__DIR__) . '/app/bootstrap.php';
    require_once dirname(__DIR__) . '/app/group_accounting.php';
    require_once dirname(__DIR__) . '/app/instructor_rates.php';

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
    rate_check((int)query('SELECT assigned_faculty_id FROM petition_groups WHERE group_id=1')->fetchColumn() === 20, 'Department Head instructor assignment persists');
    rate_check(rate_value(20) === null, 'New instructor rate is Not Set until Accounting configures it');

    $validPost = ['csrf' => 'test-csrf', 'action' => 'save_rate', 'faculty_id' => '20', 'hourly_rate' => '450.25', 'reason' => 'Initial rate review'];
    rate_check(str_contains(rate_request(12, $validPost, 'superadmin/instructor_rates.php'), 'Instructor hourly rate saved'), 'Super Admin sets an initial hourly rate');
    rate_check(rate_value(20) === '450.25', 'Initial rate persisted as authoritative profile value');
    $audit = json_decode((string)query("SELECT details FROM audit_logs WHERE action='instructor_rate_updated' ORDER BY audit_id DESC LIMIT 1")->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    rate_check($audit['previous_rate'] === null && $audit['new_rate'] === '450.25' && $audit['authority'] === 'superadmin' && $audit['reason'] === 'Initial rate review', 'Rate change audited with previous/new values, reason, and authority');
    $history = query('SELECT * FROM instructor_rate_history ORDER BY rate_history_id')->fetchAll();
    rate_check(count($history) === 1 && $history[0]['previous_rate'] === null && $history[0]['new_rate'] === '450.25'
        && (int)$history[0]['actor_user_id'] === 12 && $history[0]['reason'] === 'Initial rate review', 'Immutable rate history stores previous/new rate, actor, and reason');

    $updatePost = $validPost; $updatePost['hourly_rate'] = '0';
    rate_check(str_contains(rate_request(12, $updatePost, 'superadmin/instructor_rates.php'), 'Instructor hourly rate saved'), 'Super Admin can configure an explicit zero rate');
    rate_check(rate_value(20) === '0.00', 'Zero rate stored as 0.00, not NULL');
    rate_check((int)query('SELECT COUNT(*) FROM instructor_rate_history')->fetchColumn() === 2, 'Each accepted rate change creates exactly one history row');
    foreach (['-1', '12.345', ''] as $invalid) {
        $post = $validPost; $post['hourly_rate'] = $invalid;
        $response = rate_request(12, $post, 'superadmin/instructor_rates.php');
        rate_check(str_contains($response, 'Enter a valid non-negative amount'), 'Invalid rate rejected: ' . ($invalid === '' ? 'empty' : $invalid));
    }
    rate_check(rate_value(20) === '0.00', 'Rejected rates do not overwrite the configured rate');
    rate_check((int)query('SELECT COUNT(*) FROM instructor_rate_history')->fetchColumn() === 2, 'Rejected rates do not create history rows');

    foreach ([[10, 'Accounting'], [11, 'Department Head']] as [$actor, $label]) {
        $before = rate_value(20);
        $response = rate_request($actor, $validPost, 'superadmin/instructor_rates.php');
        rate_check(str_contains($response, 'do not have access') && rate_value(20) === $before, $label . ' direct POST to Super Admin rate handler denied');
        $_SESSION = ['user_id' => $actor, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
        try { save_instructor_rate(20, '777.77'); rate_check(false, $label . ' direct function call denied'); }
        catch (DomainException $error) { rate_check(str_contains($error->getMessage(), 'not authorized'), $label . ' direct function call denied'); }
    }
    $noCsrf = $validPost; unset($noCsrf['csrf']);
    rate_check(str_contains(rate_request(12, $noCsrf, 'superadmin/instructor_rates.php'), 'form expired'), 'Rate POST without CSRF token rejected');

    $dhAttack = ['csrf' => 'test-csrf', 'employee_id' => '', 'employee_number' => 'FAC9', 'first_name' => 'Rate', 'last_name' => 'Attack', 'email' => 'attack@example.test', 'username' => 'attack', 'password' => 'InitialTest!123', 'academic_rank' => 'Instructor I', 'current_load' => '0', 'hourly_rate' => '999.99'];
    rate_check(str_contains(rate_request(11, $dhAttack, 'department_head/add_instructor_process.php'), 'Only Super Admin'), 'Department Head instructor creation with rate field rejected');
    $adminAttack = ['csrf' => 'test-csrf', 'section' => 'instructors', 'action' => 'save_instructor', 'email' => 'attack2@example.test', 'username' => 'attack2', 'employee_number' => 'FAC10', 'first_name' => 'Rate', 'last_name' => 'Attack', 'department_id' => '1', 'academic_rank' => 'Instructor I', 'external_load_count' => '0', 'password' => 'InitialTest!123', 'hourly_rate' => '999.99'];
    rate_check(str_contains(rate_request(12, $adminAttack, 'superadmin/management_action.php'), 'Only Super Admin'), 'Super Admin instructor creation with rate field rejected; dedicated rate endpoint is required');
    rate_check((int)query("SELECT COUNT(*) FROM faculty_profiles WHERE faculty_id IN (9,10)")->fetchColumn() === 0, 'Unauthorized instructor creations were not inserted');
    rate_check((int)query('SELECT COUNT(*) FROM instructor_rate_history')->fetchColumn() === 2, 'Rejected instructor creation does not invent rate history');

    $_SESSION = accounting_session();
    query('UPDATE faculty_profiles SET hourly_rate=NULL WHERE faculty_id=20');
    try { save_group_assessment(1, '2'); rate_check(false, 'NULL rate blocks hourly calculation'); }
    catch (DomainException $error) { rate_check(str_contains($error->getMessage(), 'Super Admin must set a positive instructor hourly rate'), 'NULL rate blocks confirmed-formula calculation'); }
    query("UPDATE faculty_profiles SET hourly_rate='480.00' WHERE faculty_id=20");
    save_group_assessment(1, '2');
    $draft = query('SELECT * FROM group_assessments WHERE group_id=1')->fetch();
    rate_check($draft['rate_amount'] === '480.00' && $draft['total_amount'] === '3312.00', 'Confirmed formula uses profile rate, curriculum units, weeks, and lecture multiplier');

    // A stale unpublished draft must be recalculated after a Super Admin rate change.
    $staleRate = $validPost; $staleRate['hourly_rate'] = '650.00'; $staleRate['reason'] = 'Approved rate adjustment before publication';
    rate_check(str_contains(rate_request(12, $staleRate, 'superadmin/instructor_rates.php'), 'Instructor hourly rate saved'), 'Super Admin updates the current rate while an assessment is still a draft');
    try { publish_group_assessment(1); rate_check(false, 'Stale draft cannot be published after rate change'); }
    catch (DomainException $error) { rate_check(str_contains($error->getMessage(), 'rate changed') && str_contains($error->getMessage(), 'Recalculate'), 'Stale unpublished assessment requires recalculation before publication'); }
    $_SESSION = accounting_session();
    save_group_assessment(1, '2');
    $recalculated = query('SELECT rate_amount,total_amount,status FROM group_assessments WHERE group_id=1')->fetch();
    rate_check($recalculated['rate_amount'] === '650.00' && $recalculated['total_amount'] === '4485.00' && $recalculated['status'] === 'draft', 'Recalculation uses the current Super Admin rate');
    publish_group_assessment(1);
    $issued = query("SELECT amount FROM fee_assessments WHERE petition_id=1 AND status='issued'")->fetchColumn();
    rate_check($issued === '4485.00', 'Published assessment snapshots the recalculated amount');

    $postPublicationRate = $validPost; $postPublicationRate['hourly_rate'] = '700.00'; $postPublicationRate['reason'] = 'Later rate adjustment';
    rate_check(str_contains(rate_request(12, $postPublicationRate, 'superadmin/instructor_rates.php'), 'Instructor hourly rate saved'), 'Super Admin updates the current rate after publication');
    rate_check(rate_value(20) === '700.00', 'Updated current rate persisted');
    $snapshot = query('SELECT rate_amount,total_amount,status FROM group_assessments WHERE group_id=1')->fetch();
    rate_check($snapshot['rate_amount'] === '650.00' && $snapshot['total_amount'] === '4485.00' && $snapshot['status'] === 'issued', 'Published group assessment is not retroactively changed');
    rate_check(query("SELECT amount FROM fee_assessments WHERE petition_id=1 AND status='issued'")->fetchColumn() === '4485.00', 'Historical student assessment is preserved after rate update');
    rate_check((int)query('SELECT COUNT(*) FROM instructor_rate_history')->fetchColumn() === 4, 'Every accepted authority change is recorded exactly once');
    try { save_group_assessment(1, '2'); rate_check(false, 'Published assessment cannot be recalculated'); }
    catch (DomainException $error) { rate_check(str_contains($error->getMessage(), 'Published assessments cannot be changed'), 'Published assessment cannot be recalculated'); }

    foreach ([[10, 'Accounting'], [12, 'Super Admin']] as [$actor, $label]) {
        $_SESSION = ['user_id' => $actor, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
        try { assign_group_instructor(1, 21); rate_check(false, $label . ' cannot assign instructors'); }
        catch (DomainException $error) { rate_check(str_contains($error->getMessage(), 'not authorized'), $label . ' cannot assign petition instructors'); }
    }
    foreach ([[11, 'Department Head'], [12, 'Super Admin']] as [$actor, $label]) {
        $_SESSION = ['user_id' => $actor, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'test-csrf'];
        try { save_group_assessment(1, '1'); rate_check(false, $label . ' cannot calculate payments'); }
        catch (DomainException $error) { rate_check(str_contains($error->getMessage(), 'not authorized'), $label . ' cannot calculate petition payments'); }
    }
    rate_check((int)query('SELECT assigned_faculty_id FROM petition_groups WHERE group_id=1')->fetchColumn() === 20, 'Unauthorized assignment attempts left the instructor unchanged');

    $departmentHeadPage = rate_request(11, [], 'department_head/departHead_instructors.php', 'GET');
    rate_check(str_contains($departmentHeadPage, 'Rate / hr') && str_contains($departmentHeadPage, 'Not Set')
        && str_contains($departmentHeadPage, 'Hourly rates are set by Super Admin') && !str_contains($departmentHeadPage, 'name="hourly_rate"'),
        'Department Head UI shows read-only Rate / hr and Not Set');
    $accountingPage = rate_request(10, [], 'accounting/accounting_dashboard.php', 'GET');
    rate_check(str_contains($accountingPage, 'Instructor Rate Management') && str_contains($accountingPage, 'Search instructor or employee number')
        && str_contains($accountingPage, 'maintained by Super Admin') && str_contains($accountingPage, 'Read-only')
        && !str_contains($accountingPage, 'name="hourly_rate"') && !str_contains($accountingPage, 'Save Rate'),
        'Accounting UI is read-only and cannot submit rate changes');
    $ratePage = rate_request(12, [], 'superadmin/instructor_rates.php', 'GET');
    rate_check(str_contains($ratePage, 'name="hourly_rate"') && str_contains($ratePage, 'Save Rate')
        && str_contains($ratePage, 'Rate Change History') && str_contains($ratePage, 'Initial rate review'),
        'Super Admin UI exposes rate search, editing, and immutable history');
    $adminPage = rate_request(12, [], 'superadmin/management.php', 'GET', ['section' => 'instructors']);
    rate_check(str_contains($adminPage, 'Not Set') && !str_contains($adminPage, 'name="hourly_rate"'),
        'Super Admin instructor management summary remains read-only and links rate changes to the dedicated page');

    // Simulate a deployment where migration 034 has not been applied. The page
    // must remain usable and the save path must fail closed with a clear message.
    query('DROP TABLE instructor_rate_history');
    $degradedPage = rate_request(12, [], 'superadmin/instructor_rates.php', 'GET');
    rate_check(str_contains($degradedPage, 'Apply migration 034') && !str_contains($degradedPage, 'name="hourly_rate"'),
        'Super Admin rate page fails closed, without an edit form, when migration 034 is absent');
    $degradedSave = rate_request(12, $validPost, 'superadmin/instructor_rates.php');
    rate_check(str_contains($degradedSave, 'Apply migration 034'), 'Rate save fails closed when migration 034 is absent');
    echo "$checks checks passed.\n";
} catch (Throwable $error) {
    echo 'FAIL: ' . $error->getMessage() . "\n";
    exit(1);
} finally {
    if (isset($server)) { db(true); $server->exec('DROP DATABASE IF EXISTS ' . $database); }
}
