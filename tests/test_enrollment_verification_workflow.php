<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/database_schema.php';
require_once dirname(__DIR__) . '/app/academic_setup.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/student_settings.php';
require_once dirname(__DIR__) . '/app/student_auth.php';
date_default_timezone_set('UTC');

// Child requests exercise the real protected pages and POST controller.
if (($argv[1] ?? '') === 'request') {
    if (!preg_match('/^evsu_enrollment_test_[a-f0-9]{12}$/D', env('DB_DATABASE'))) exit(2);
    $request = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $_SERVER['REQUEST_METHOD'] = $request['method'] ?? 'GET';
    $_SERVER['SCRIPT_NAME'] = $request['script'] ?? '/superadmin/management.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SESSION = array_merge([
        'user_id' => $request['actor'],
        'auth_version' => $request['version'] ?? 1,
        'last_seen' => time(),
        'csrf' => 'fixture-csrf',
    ], $request['session'] ?? []);
    $_GET = $request['get'] ?? [];
    $_POST = $request['post'] ?? [];
    array_walk_recursive($_POST, static function (&$value): void { $value = (string)$value; });
    register_shutdown_function(function (): void {
        echo "\nRESULT:" . json_encode(['flash' => $_SESSION['flash'] ?? '', 'status' => http_response_code()]);
    });
    $page = $request['page'] ?? 'management';
    if ($page === 'dashboard') require dirname(__DIR__) . '/student/student_dashboard.php';
    elseif ($page === 'apply') require dirname(__DIR__) . '/student/student_apply.php';
    else require dirname(__DIR__) . '/superadmin/' . (($request['action'] ?? false) ? 'management_action.php' : 'management.php');
    exit;
}

$testDatabase = 'evsu_enrollment_test_' . bin2hex(random_bytes(6));
$testUser = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
$testPassword = env('LOGIN_TEST_DB_PASSWORD', env('LOGIN_TEST_DB_USERNAME') !== '' ? '' : env('DB_PASSWORD'));
$server = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4',
    $testUser, $testPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$created = false; $failed = false; $checks = 0;

function enrollment_check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
    echo "PASS: {$label}\n";
}

function request_test(int $actor, array $post = [], array $get = [], string $method = 'POST', bool $action = true, array $session = [], string $page = 'management'): string {
    $process = proc_open([PHP_BINARY, __FILE__, 'request'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    fwrite($pipes[0], json_encode(compact('actor', 'post', 'get', 'method', 'action', 'session', 'page')));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) throw new RuntimeException('Request failed: ' . $err . ' ' . $out);
    return $out;
}

try {
    $server->exec('CREATE DATABASE ' . $testDatabase . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created = true;
    putenv('DB_DATABASE=' . $testDatabase);
    putenv('DB_USERNAME=' . $testUser);
    putenv('DB_PASSWORD=' . $testPassword);
    putenv('APP_ENV=test');
    $schema = str_replace('evsu_petition_system', $testDatabase, file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $schema)) as $statement) {
        if (trim($statement) !== '') $server->exec($statement);
    }
    validate_database_schema(db());

    query("INSERT INTO departments (department_code,department_name) VALUES ('TEST','Test Department')");
    $department = (int)db()->lastInsertId();
    query("INSERT INTO programs (department_id,program_code,program_name,is_active) VALUES (?,'BSIT','BS Information Technology',1)", [$department]);
    $program = (int)db()->lastInsertId();
    query("INSERT INTO users (email,username,password_hash,role,is_active) VALUES ('admin@example.test','testadmin',?,'superadmin',1)",
        [password_hash('TestPassword!123', PASSWORD_DEFAULT)]);
    $admin = (int)db()->lastInsertId();
    query("INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (?, 'ADMIN','Test','Administrator',?)", [$admin, $department]);

    $studentEmail = 'student.personal@gmail.com';
    // Preserve the personal-email registration policy for this isolated workflow.
    query("UPDATE system_settings SET setting_value='0' WHERE setting_key='require_evsu_email'");
    $challenge = bin2hex(random_bytes(32));
    query("INSERT INTO student_otps (challenge_id,email,purpose,otp_hash,expires_at,consumed_at)
        VALUES (?,?,'registration',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE),UTC_TIMESTAMP())",
        [$challenge, $studentEmail, password_hash('otp-fixture', PASSWORD_DEFAULT)]);
    $_SESSION['student_pending'] = [
        'purpose' => 'registration',
        'verified_until' => time() + 900,
        'email' => $studentEmail,
        'password_hash' => password_hash('StudentPassword!123', PASSWORD_DEFAULT),
        'number' => '223344',
        'challenge' => $challenge,
    ];
    $registeredUser = complete_student_registration('Personal', 'Student', $program, 2);
    $studentUser = (int)$registeredUser['user_id'];
    $student = (int)query('SELECT student_id FROM students WHERE user_id=?', [$studentUser])->fetchColumn();
    enrollment_check($student > 0 && $registeredUser['role'] === 'student', 'Registration creates a student account with a personal email');
    enrollment_check(!isset($_SESSION['student_pending']), 'Registration clears the pending verification session');

    query("INSERT INTO semesters (academic_year,semester,is_active,petition_open_at,petition_close_at)
        VALUES ('2090-2091','1st Semester',1,DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))");
    $term = (int)db()->lastInsertId();
    query("INSERT INTO subjects (subject_code,subject_name,units,department_id,is_active) VALUES ('TEST-101','Test Petition Subject',3,?,1)", [$department]);
    $subject = (int)db()->lastInsertId();
    query('INSERT INTO subject_programs (subject_id,program_id) VALUES (?,?)', [$subject, $program]);
    query('INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (?,?,1,0,1)', [$subject, $term]);

    enrollment_check(!student_has_verified_enrollment($student), 'Registration does not fabricate a verified enrollment');
    enrollment_check(count(pending_enrollment_students()) === 1, 'Newly registered student appears in pending enrollment queue');
    $pendingNotifications = (int)query("SELECT COUNT(*) FROM notifications WHERE user_id=? AND notification_type='enrollment_pending'", [$admin])->fetchColumn();
    enrollment_check($pendingNotifications === 1, 'Registration notifies Super Admin of pending enrollment');

    notify_pending_enrollment($student);
    notify_pending_enrollment($student);
    $pendingNotifications = (int)query("SELECT COUNT(*) FROM notifications WHERE user_id=? AND notification_type='enrollment_pending'", [$admin])->fetchColumn();
    enrollment_check($pendingNotifications === 1, 'Pending-enrollment notification is idempotent');

    $pendingHtml = request_test($admin, [], ['section' => 'academic_setup'], 'GET', false);
    enrollment_check(str_contains($pendingHtml, 'Pending Enrollment Verification'), 'Academic Setup renders pending verification section');
    enrollment_check(str_contains($pendingHtml, 'Personal Student') && str_contains($pendingHtml, $studentEmail) && str_contains($pendingHtml, '223344'), 'Pending queue shows name, email and student ID');
    enrollment_check(str_contains($pendingHtml, 'Verify Enrollment') && str_contains($pendingHtml, 'value="save_enrollment"'), 'Pending queue provides the existing enrollment action');

    $pendingDashboard = request_test($studentUser, [], [], 'GET', false, [], 'dashboard');
    enrollment_check(str_contains($pendingDashboard, 'Enrollment Verification: Pending'), 'Student dashboard shows pending enrollment status');
    enrollment_check(str_contains($pendingDashboard, 'Please contact the System Administrator'), 'Dashboard uses the corrected pending message');

    $pendingApply = request_test($studentUser, [], [], 'GET', false, [], 'apply');
    enrollment_check(str_contains($pendingApply, 'Your enrollment is pending verification. Please contact the System Administrator'), 'Apply page uses the corrected pending warning');
    enrollment_check(count(available_offerings(query('SELECT * FROM students WHERE student_id=?', [$student])->fetch())) === 0, 'Unverified student cannot see petition subjects');

    $denied = request_test($studentUser, [
        'csrf' => 'fixture-csrf', 'action' => 'save_enrollment', 'section' => 'academic_setup',
        'student_id' => (string)$student, 'semester_id' => (string)$term, 'program_id' => (string)$program, 'year_level' => '3',
    ]);
    enrollment_check(str_contains($denied, 'do not have access'), 'Non-admin cannot invoke enrollment verification');
    enrollment_check((int)query('SELECT COUNT(*) FROM student_term_enrollments WHERE student_id=?', [$student])->fetchColumn() === 0, 'Denied non-admin request creates no enrollment');

    $verifiedHtml = request_test($admin, [
        'csrf' => 'fixture-csrf', 'action' => 'save_enrollment', 'section' => 'academic_setup',
        'student_id' => (string)$student, 'semester_id' => (string)$term, 'program_id' => (string)$program, 'year_level' => '3',
    ]);
    enrollment_check(str_contains($verifiedHtml, 'Student enrollment verified and saved.'), 'Super Admin verification succeeds');

    $enrollment = query('SELECT * FROM student_term_enrollments WHERE student_id=?', [$student])->fetch();
    enrollment_check($enrollment && (int)$enrollment['semester_id'] === $term && $enrollment['status'] === 'enrolled', 'Verification stores one enrolled term record');
    enrollment_check((int)query('SELECT year_level FROM students WHERE student_id=?', [$student])->fetchColumn() === 3, 'Verification corrects the declared year level from official input');
    enrollment_check((int)query('SELECT COUNT(*) FROM student_term_enrollments WHERE student_id=?', [$student])->fetchColumn() === 1, 'Verification prevents duplicate enrollment rows');

    $auditDetails = query("SELECT details FROM audit_logs WHERE action='academic_enrollment_saved' ORDER BY audit_id DESC LIMIT 1")->fetchColumn();
    enrollment_check(is_string($auditDetails) && str_contains($auditDetails, '"semester_id"') && str_contains($auditDetails, '"year_level":3'), 'Enrollment verification writes audit details');

    $verifiedNotification = query("SELECT title,message FROM notifications WHERE user_id=? AND notification_type='enrollment_verified'", [$studentUser])->fetch();
    enrollment_check($verifiedNotification && str_contains($verifiedNotification['message'], 'has been verified'), 'Student receives enrollment verification notification');

    $profile = query('SELECT s.*,p.program_name,p.department_id FROM students s JOIN programs p ON p.program_id=s.program_id WHERE s.student_id=?', [$student])->fetch();
    $offers = available_offerings($profile);
    enrollment_check(count($offers) === 1 && (int)$offers[0]['subject_id'] === $subject && (int)$offers[0]['semester_id'] === $term, 'Verified enrollment immediately exposes eligible petition subject');

    $verifiedDashboard = request_test($studentUser, [], [], 'GET', false, [], 'dashboard');
    enrollment_check(str_contains($verifiedDashboard, 'Enrollment Verification: Verified'), 'Student dashboard updates to verified without re-login');
    enrollment_check(str_contains($verifiedDashboard, '2090-2091'), 'Student dashboard shows the verified term');

    $verifiedApply = request_test($studentUser, [], [], 'GET', false, [], 'apply');
    enrollment_check(str_contains($verifiedApply, 'Test Petition Subject') && str_contains($verifiedApply, '2090-2091'), 'Apply page immediately shows verified term and subject');
    enrollment_check(!str_contains($verifiedApply, 'Your enrollment is pending verification.'), 'Apply page no longer shows pending warning after verification');

    $afterVerificationHtml = request_test($admin, [], ['section' => 'academic_setup'], 'GET', false);
    enrollment_check(str_contains($afterVerificationHtml, 'No students are awaiting enrollment verification.'), 'Verified student leaves the pending queue');

    request_test($admin, [
        'csrf' => 'fixture-csrf', 'action' => 'save_enrollment', 'section' => 'academic_setup',
        'student_id' => (string)$student, 'semester_id' => (string)$term, 'program_id' => (string)$program, 'year_level' => '3',
    ]);
    enrollment_check((int)query('SELECT COUNT(*) FROM student_term_enrollments WHERE student_id=?', [$student])->fetchColumn() === 1, 'Re-verification updates without duplicate rows');
    enrollment_check((int)query("SELECT COUNT(*) FROM notifications WHERE user_id=? AND notification_type='enrollment_verified'", [$studentUser])->fetchColumn() === 1, 'Re-verification does not duplicate the student notification');

    $enrollmentBeforeSettings = query('SELECT * FROM student_term_enrollments WHERE student_id=?', [$student])->fetch();
    $_SESSION = ['user_id' => $studentUser, 'auth_version' => 1, 'last_seen' => time(), 'csrf' => 'fixture-csrf'];
    update_student_settings(['first_name' => 'Updated', 'middle_name' => '', 'last_name' => 'Student', 'year_level' => '4']);
    $enrollmentAfterSettings = query('SELECT * FROM student_term_enrollments WHERE student_id=?', [$student])->fetch();
    enrollment_check((int)query('SELECT year_level FROM students WHERE student_id=?', [$student])->fetchColumn() === 4, 'Student Settings can still correct self-declared year level');
    enrollment_check($enrollmentBeforeSettings === $enrollmentAfterSettings, 'Student Settings do not overwrite verified enrollment');
    $profileAfterSettings = query('SELECT s.*,p.program_name,p.department_id FROM students s JOIN programs p ON p.program_id=s.program_id WHERE s.student_id=?', [$student])->fetch();
    enrollment_check(count(available_offerings($profileAfterSettings)) === 1, 'Eligibility still relies on verified enrollment after settings change');
} catch (Throwable $error) {
    $failed = true;
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . "\n");
} finally {
    if ($created) {
        db(true);
        $server->exec('DROP DATABASE ' . $testDatabase);
    }
}
echo "{$checks} checks passed; isolated enrollment workflow resources removed.\n";
exit($failed ? 1 : 0);
