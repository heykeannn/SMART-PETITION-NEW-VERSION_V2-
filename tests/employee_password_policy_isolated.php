<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$testDatabase = 'evsu_employee_password_' . bin2hex(random_bytes(6));
$databaseUser = env('LOGIN_TEST_DB_USERNAME', 'root');
$databasePassword = env('LOGIN_TEST_DB_PASSWORD', '');
$admin = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4',
    $databaseUser, $databasePassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$temporaryDirectory = sys_get_temp_dir() . '/evsu_employee_password_' . bin2hex(random_bytes(6));
mkdir($temporaryDirectory, 0700);
$databaseCreated = false;
$httpProcess = null;
$passed = [];
$exitCodeEmployeePassword = 0;
function expect_employee_password(bool $condition, string $description): void {
    global $passed;
    if (!$condition) throw new RuntimeException($description);
    $passed[] = $description;
}
function expect_login(bool $condition, string $description): void { expect_employee_password($condition, $description); }
function student_http(string $base, string $path, array &$cookies, ?array $data = null): array {
    $headers = "Connection: close\r\n";
    if ($cookies) $headers .= 'Cookie: ' . implode('; ', array_map(fn($key, $value) => $key . '=' . $value, array_keys($cookies), $cookies)) . "\r\n";
    $options = ['method'=>$data === null ? 'GET' : 'POST', 'header'=>$headers, 'ignore_errors'=>true, 'follow_location'=>0, 'timeout'=>10];
    if ($data !== null) { $options['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $options['content'] = http_build_query($data); }
    $body = file_get_contents($base . $path, false, stream_context_create(['http'=>$options]));
    $response = $http_response_header ?? [];
    $location = '';
    foreach ($response as $header) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $match)) $cookies[$match[1]] = $match[2];
        if (stripos($header, 'Location: ') === 0) $location = substr($header, 10);
    }
    preg_match('/name="csrf" value="([^"]+)"/', $body ?: '', $token);
    return ['status'=>$response[0] ?? '', 'location'=>$location, 'body'=>$body, 'csrf'=>$token[1] ?? ''];
}
function expire_temporary_password_session(string $sessionId, string $sessionDirectory, string $temporaryPassword): bool {
    $code = 'session_name("EVSUPETITION"); session_save_path($argv[1]); session_id($argv[2]); session_start(); '
        . 'if (!isset($_SESSION["temporary_password_change"])) exit(2); '
        . 'if (str_contains((string)file_get_contents($argv[1] . "/sess_" . $argv[2]), $argv[3])) exit(3); '
        . '$_SESSION["temporary_password_change"]["expires_at"] = time() - 1; session_write_close();';
    $process = proc_open([PHP_BINARY, '-r', $code, $sessionDirectory, $sessionId, $temporaryPassword], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
    if (!is_resource($process)) return false;
    fclose($pipes[0]); stream_get_contents($pipes[1]); fclose($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[2]);
    return proc_close($process) === 0;
}

try {
    $admin->exec('CREATE DATABASE `' . $testDatabase . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databaseCreated = true;
    foreach (['DB_DATABASE'=>$testDatabase,'DB_USERNAME'=>$databaseUser,'DB_PASSWORD'=>$databasePassword,
        'APP_KEY'=>bin2hex(random_bytes(32)),'APP_ENV'=>'test'] as $key=>$value) putenv($key . '=' . $value);
    $schema = str_replace('evsu_petition_system', $testDatabase, file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    $schema = preg_replace('/^--.*$/m', '', $schema);
    foreach (explode(';', $schema) as $statement) if (trim($statement) !== '') $admin->exec($statement);
    require_once dirname(__DIR__) . '/app/auth.php';
    require_once dirname(__DIR__) . '/app/temporary_employee_password.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['SCRIPT_NAME'] = '/employee/employee_login.php';
    session_save_path($temporaryDirectory);
    session_start();

    query("INSERT INTO departments (department_code,department_name) VALUES ('TEST','Test Department')");
    $departmentId = (int)db()->lastInsertId();
    $employeePassword = bin2hex(random_bytes(20));
    $password = $employeePassword;
    foreach (array_diff(array_keys(DASHBOARDS), ['student']) as $role) {
        $mustChange = env('EMPLOYEE_PASSWORD_BROWSER_PREVIEW') === '1' && $role === 'department_head' ? 1 : 0;
        query('INSERT INTO users (email,username,password_hash,role,must_change_password) VALUES (?,?,?,?,?)',
            [$role . '@example.test', $role, password_hash($employeePassword, PASSWORD_DEFAULT), $role, $mustChange]);
        $employeeUserId = (int)db()->lastInsertId();
        query('INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,?,?,?)',
            [$employeeUserId, 'TEST-' . $role, 'Test', 'Employee', $departmentId]);
    }
    if (env('EMPLOYEE_PASSWORD_BROWSER_PREVIEW') === '1') {
        $adminId = (int)query("SELECT user_id FROM users WHERE role='superadmin' LIMIT 1")->fetchColumn();
        $headId = (int)query("SELECT user_id FROM users WHERE role='department_head' LIMIT 1")->fetchColumn();
        audit('employee_temporary_password_issued', $adminId, $headId,
            json_encode(['credential_version'=>1], JSON_THROW_ON_ERROR));
    }
    query("INSERT INTO users(email,role) VALUES ('student@example.test','student')");
    $studentUserId = (int)db()->lastInsertId();
    expect_employee_password(temporary_employee_password_error('riverstone') === null,
        'Lowercase-only temporary password passes the shared policy');
    expect_employee_password(temporary_employee_password_error('') !== null,
        'Empty temporary password is rejected');
    expect_employee_password(temporary_employee_password_error('short7') !== null,
        'Password shorter than eight characters is rejected');
    expect_employee_password(temporary_employee_password_error('Password123') !== null,
        'Common and predictable password is rejected');
    expect_employee_password(temporary_employee_password_error('riverstone' . str_repeat('x', 64)) !== null,
        'Temporary password exceeding the 72-byte bcrypt limit is rejected');

    $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$listener) throw new RuntimeException('Could not allocate isolated test port.');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    $httpBase = 'http://' . $address;
    putenv('APP_URL=' . $httpBase);
    putenv('SESSION_SECURE=0');
    $httpProcess = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $temporaryDirectory, '-S', $address, '-t', dirname(__DIR__)],
        [['pipe','r'],['file',$temporaryDirectory . '/http.log','a'],['file',$temporaryDirectory . '/http.log','a']], $pipes,
        dirname(__DIR__), null, ['bypass_shell'=>true]);
    if (!is_resource($httpProcess)) throw new RuntimeException('Could not start isolated HTTP server.');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt=0; $attempt<50; $attempt++) {
        $socket = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($socket) { fclose($socket); $ready = true; break; }
        usleep(100000);
    }
    expect_employee_password($ready, 'Isolated authenticated HTTP server is ready');
    $browserPreview = env('EMPLOYEE_PASSWORD_BROWSER_PREVIEW') === '1';
    if ($browserPreview) {
        fwrite(STDOUT, 'BROWSER_PREVIEW_READY ' . json_encode([
            'url'=>$httpBase,
            'superadmin_username'=>'superadmin',
            'superadmin_password'=>$employeePassword,
            'employee_username'=>'department_head',
            'employee_initial_password'=>$employeePassword,
        ], JSON_UNESCAPED_SLASHES) . PHP_EOL);
        fflush(STDOUT);
        sleep(180);
    } else {
        query('DELETE FROM auth_rate_limits');
        require __DIR__ . '/employee_password_reset_http_checks.php';
        query('DELETE FROM auth_rate_limits');
        for ($attempt = 0; $attempt < 10; $attempt++) employee_login('department_head', 'incorrect-password');
        expect_employee_password(employee_login('department_head', $password) === null,
            'Employee login rate limit remains enforced after ten failed attempts');
        query('DELETE FROM auth_rate_limits');
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    $exitCodeEmployeePassword = 1;
} finally {
    if (is_resource($httpProcess)) { proc_terminate($httpProcess); proc_close($httpProcess); }
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    if ($databaseCreated) $admin->exec('DROP DATABASE `' . $testDatabase . '`');
    foreach (glob($temporaryDirectory . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
    rmdir($temporaryDirectory);
}
foreach ($passed as $description) echo 'PASS: ' . $description . PHP_EOL;
echo count($passed) . " isolated employee-password checks passed; temporary database and HTTP server removed.\n";
exit($exitCodeEmployeePassword ?? 0);
