<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
date_default_timezone_set('UTC');

// All fixture accounts live in a separate, randomly named database.
$testDatabase = 'evsu_login_test_' . bin2hex(random_bytes(6));
$testUsernameOverride = env('LOGIN_TEST_DB_USERNAME');
$testUsername = $testUsernameOverride !== '' ? $testUsernameOverride : env('DB_USERNAME');
// Windows PowerShell removes environment variables assigned an empty string.
$testPassword = env('LOGIN_TEST_DB_PASSWORD', $testUsernameOverride !== '' ? '' : env('DB_PASSWORD'));
$admin = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4', $testUsername, $testPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$temporaryDirectory = sys_get_temp_dir() . '/evsu_login_' . bin2hex(random_bytes(6));
mkdir($temporaryDirectory, 0700);
$smtpProcess = null;
$databaseCreated = false;
$passed = [];
$failed = false;
function expect_login(bool $condition, string $description): void {
    global $passed;
    if (!$condition) throw new RuntimeException($description);
    $passed[] = $description;
}
function otp_fixture(int $studentId, string $code, int $lifetime = 300): string {
    $challenge = bin2hex(random_bytes(32));
    query('INSERT INTO student_otps (challenge_id, student_id, otp_hash, expires_at) VALUES (?, ?, ?, ?)', [$challenge, $studentId, password_hash(hash_hmac('sha256', $code, app_key()), PASSWORD_DEFAULT), gmdate('Y-m-d H:i:s', time() + $lifetime)]);
    return $challenge;
}
try {
    $admin->exec('CREATE DATABASE `' . $testDatabase . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databaseCreated = true;
    foreach (['DB_DATABASE'=>$testDatabase, 'DB_USERNAME'=>$testUsername, 'DB_PASSWORD'=>$testPassword, 'APP_KEY'=>bin2hex(random_bytes(32)), 'APP_ENV'=>'test', 'STUDENT_EMAIL_DOMAINS'=>'example.test', 'SMTP_HOST'=>'127.0.0.1', 'SMTP_USERNAME'=>'', 'SMTP_PASSWORD'=>'', 'SMTP_ENCRYPTION'=>'', 'SMTP_FROM_EMAIL'=>'noreply@example.test'] as $key=>$value) putenv($key . '=' . $value);
    $sql = str_replace('evsu_petition_system', $testDatabase, file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') $admin->exec($statement);
    $rosterMigration = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__) . '/assets/database/migrations/009_official_student_roster.sql'));
    $admin->exec($rosterMigration);
    // current_schema.sql intentionally has no application-specific setting
    // seed; this suite toggles the registration policy and needs its default.
    $admin->exec("INSERT INTO `{$testDatabase}`.system_settings (setting_key, setting_value) VALUES ('require_evsu_email', '1')");
    require_once dirname(__DIR__) . '/app/auth.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    session_save_path($temporaryDirectory);
    session_start();

    query("INSERT INTO departments (department_code, department_name) VALUES ('TEST', 'Test Department')");
    $departmentId = (int)db()->lastInsertId();
    query("INSERT INTO programs (department_id, program_code, program_name) VALUES (?, 'TEST', 'Test Program')", [$departmentId]);
    $programId = (int)db()->lastInsertId();
    query("INSERT INTO users (email, role) VALUES ('student@example.test', 'student')");
    $studentUserId = (int)db()->lastInsertId();
    query("INSERT INTO students (user_id, student_number, first_name, last_name, program_id, year_level) VALUES (?, 'TEST-STUDENT', 'Test', 'Student', ?, 1)", [$studentUserId, $programId]);
    $studentId = (int)db()->lastInsertId();
    $password = bin2hex(random_bytes(16));
    foreach (array_diff(array_keys(DASHBOARDS), ['student']) as $role) {
        query('INSERT INTO users (email, username, password_hash, role) VALUES (?, ?, ?, ?)', [$role . '@example.test', $role, password_hash($password, PASSWORD_DEFAULT), $role]);
        $employeeUserId = (int)db()->lastInsertId();
        query("INSERT INTO employees (user_id, employee_number, first_name, last_name, department_id) VALUES (?, ?, 'Test', 'Employee', ?)", [$employeeUserId, 'TEST-' . $role, $departmentId]);
        $employee = employee_login($role, $password);
        expect_login($employee !== null && $employee['role'] === $role && profile($employee)['user_id'] == $employeeUserId, 'Employee username login and profile: ' . $role);
    }
    expect_login(employee_login('superadmin@example.test', $password)['role'] === 'superadmin', 'Employee email login');
    expect_login(employee_login('superadmin', 'incorrect-password') === null, 'Wrong employee password rejected');
    expect_login(employee_login('missing-user', $password) === null, 'Unknown employee rejected');
    expect_login(employee_login('student@example.test', $password) === null, 'Student cannot use employee login');
    query("UPDATE users SET is_active=0 WHERE username='accounting'");
    expect_login(employee_login('accounting', $password) === null, 'Inactive employee rejected');
    try {
        query("INSERT INTO users (email, role) VALUES ('student@example.test', 'student')");
        throw new RuntimeException('Duplicate email accepted');
    } catch (PDOException $error) {
        expect_login($error->getCode() === '23000', 'Database prevents duplicate account emails');
    }

    $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$listener) throw new RuntimeException('Unable to allocate local SMTP port.');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    $port = substr(strrchr($address, ':'), 1);
    putenv('SMTP_PORT=' . $port);
    $messageFile = $temporaryDirectory . '/message.eml';
    $smtpProcess = proc_open([PHP_BINARY, __DIR__ . '/smtp_server.php', $port, $messageFile], [['pipe','r'], ['file',$temporaryDirectory . '/smtp.log','a'], ['file',$temporaryDirectory . '/smtp.log','a']], $pipes, dirname(__DIR__), null, ['bypass_shell'=>true]);
    if (!is_resource($smtpProcess)) throw new RuntimeException('Unable to start local SMTP sink.');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 0.1);
        if ($socket) { fclose($socket); $ready = true; break; }
        usleep(100000);
    }
    expect_login($ready, 'Local SMTP sink ready (no external mail)');
    request_otp('student@example.test');
    $challenge = $_SESSION['otp_challenge'];
    $message = is_file($messageFile) ? file_get_contents($messageFile) : '';
    expect_login(preg_match('/Your login code is: (\d{6})/', $message, $matches) === 1, 'Student OTP issued and delivered to local sink');
    $otp = $matches[1];
    $stored = query('SELECT * FROM student_otps WHERE challenge_id=?', [$challenge])->fetch();
    expect_login($stored && !$stored['revoked_at'] && $stored['otp_hash'] !== $otp && password_verify(hash_hmac('sha256', $otp, app_key()), $stored['otp_hash']), 'OTP stored as a hash, not plaintext');
    try {
        request_otp('student@example.test');
        throw new RuntimeException('OTP cooldown was bypassed');
    } catch (DomainException $error) { $passed[] = 'OTP request cooldown enforced'; }
    $student = verify_otp($challenge, $otp);
    expect_login($student !== null && (int)$student['user_id'] === $studentUserId, 'Student verifies correct OTP');
    login_user($student);
    expect_login(current_user()['role'] === 'student' && profile(current_user())['student_id'] == $studentId, 'Student login establishes authenticated session and profile');
    expect_login(verify_otp($challenge, $otp) === null, 'Consumed OTP cannot be reused');
    $expired = otp_fixture($studentId, '123456', -1);
    expect_login(verify_otp($expired, '123456') === null, 'Expired OTP rejected');
    $limited = otp_fixture($studentId, '123456');
    for ($attempt = 0; $attempt < 5; $attempt++) expect_login(verify_otp($limited, '000000') === null, 'Incorrect OTP attempt ' . ($attempt + 1) . ' rejected');
    expect_login(verify_otp($limited, '123456') === null, 'Correct OTP rejected after five failed attempts');
    $inactive = otp_fixture($studentId, '123456');
    query('UPDATE users SET is_active=0 WHERE user_id=?', [$studentUserId]);
    expect_login(verify_otp($inactive, '123456') === null && current_user() === null, 'Inactive student rejected and existing session invalidated');
    try {
        request_otp('student@outside.test');
        throw new RuntimeException('Unapproved student email domain accepted');
    } catch (DomainException $error) { $passed[] = 'Unapproved student email domain rejected'; }
    require __DIR__ . '/student_registration_checks.php';
    if (env('LOGIN_TEST_REGISTRATION_ONLY') !== '1') {
        require __DIR__ . '/student_password_reset_checks.php';
        require __DIR__ . '/student_http_checks.php';
    }
} catch (Throwable $error) {
    $failed = true;
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    if (is_resource($smtpProcess)) { proc_terminate($smtpProcess); proc_close($smtpProcess); }
    if ($databaseCreated) $admin->exec('DROP DATABASE `' . $testDatabase . '`');
    foreach (glob($temporaryDirectory . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
    rmdir($temporaryDirectory);
}
foreach ($passed as $description) echo 'PASS: ' . $description . PHP_EOL;
echo count($passed) . " checks passed. Temporary database and mail removed.\n";
exit($failed ? 1 : 0);
