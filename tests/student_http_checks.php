<?php
// Exercise real controllers, cookies, CSRF, and redirects against the isolated DB.
function student_http(string $base, string $path, array &$cookies, ?array $data = null): array {
    $headers = "Connection: close\r\n";
    if ($cookies) $headers .= 'Cookie: ' . implode('; ', array_map(fn($k,$v)=>$k.'='.$v, array_keys($cookies), $cookies)) . "\r\n";
    $options = ['method'=>$data === null ? 'GET' : 'POST', 'header'=>$headers, 'ignore_errors'=>true, 'follow_location'=>0, 'timeout'=>10];
    if ($data !== null) { $options['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $options['content'] = http_build_query($data); }
    $body = file_get_contents($base.$path, false, stream_context_create(['http'=>$options]));
    $response = $http_response_header ?? [];
    $location = '';
    foreach ($response as $header) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $m)) $cookies[$m[1]] = $m[2];
        if (stripos($header, 'Location: ') === 0) $location = substr($header, 10);
    }
    preg_match('/name="csrf" value="([^"]+)"/', $body ?: '', $token);
    return ['status'=>$response[0] ?? '', 'location'=>$location, 'body'=>$body, 'csrf'=>$token[1] ?? ''];
}
$httpListener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!$httpListener) throw new RuntimeException('Could not allocate HTTP test port');
$httpAddress = stream_socket_get_name($httpListener, false);
fclose($httpListener);
$httpBase = 'http://'.$httpAddress;
$oldAppUrl = env('APP_URL'); $oldSecure = env('SESSION_SECURE');
putenv('APP_URL='.$httpBase); putenv('SESSION_SECURE=0');
$httpProcess = proc_open([PHP_BINARY, '-d', 'session.save_path='.$temporaryDirectory, '-S', $httpAddress, '-t', dirname(__DIR__)], [['pipe','r'], ['file',$temporaryDirectory.'/http.log','a'], ['file',$temporaryDirectory.'/http.log','a']], $httpPipes, dirname(__DIR__), null, ['bypass_shell'=>true]);
try {
    if (!is_resource($httpProcess)) throw new RuntimeException('Could not start HTTP test server');
    fclose($httpPipes[0]);
    $httpReady = false;
    for ($i=0; $i<50; $i++) {
        $socket = @stream_socket_client('tcp://'.$httpAddress, $errno, $errstr, 0.1);
        if ($socket) { fclose($socket); $httpReady = true; break; }
        usleep(100000);
    }
    expect_login($httpReady, 'Isolated HTTP test server ready');
    query('DELETE FROM auth_rate_limits');
    require __DIR__ . '/employee_password_reset_http_checks.php';
    query('DELETE FROM auth_rate_limits');
    $cookies = [];
    $response = student_http($httpBase, '/student/student_register.php', $cookies);
    expect_login($response['location'] === '/student/student_login.php?mode=signup', 'HTTP profile completion redirects unverified visitors');
    $response = student_http($httpBase, '/student/student_login.php?mode=signup', $cookies);
    expect_login(str_contains($response['status'], '200') && $response['csrf'] !== '', 'HTTP signup form renders with CSRF protection');
    $csrf = $response['csrf'];
    $response = student_http($httpBase, '/student/student_login.php', $cookies, ['action'=>'signup','evsuemail'=>'web@example.test','student_number'=>'WEB-001','password'=>$newPassword]);
    expect_login(str_contains($response['status'], '419'), 'HTTP signup rejects missing CSRF token');
    $response = student_http($httpBase, '/student/student_login.php', $cookies, ['csrf'=>$csrf,'action'=>'signup','evsuemail'=>'web@example.test','student_number'=>'WEB-001','password'=>$newPassword]);
    if ($response['location'] !== '/student/otpVerify.php') {
        preg_match('/<p class="auth_message"[^>]*>(.*?)<\/p>/s', $response['body'], $errorMessage);
        throw new RuntimeException('HTTP signup redirect: '.$response['status'].' '.$response['location'].' '.strip_tags($errorMessage[1] ?? substr($response['body'], 0, 120)));
    }
    expect_login(true, 'HTTP signup redirects to OTP verification');
    $code = delivered_student_code($messageFile);
    $response = student_http($httpBase, '/student/otpVerify.php', $cookies);
    $response = student_http($httpBase, '/student/otpVerify.php', $cookies, ['csrf'=>$response['csrf'],'otp'=>str_split($code)]);
    expect_login($response['location'] === '/student/student_register.php', 'HTTP verified signup redirects to required profile step');
    $response = student_http($httpBase, '/student/student_register.php', $cookies);
    $response = student_http($httpBase, '/student/student_register.php', $cookies, ['csrf'=>$response['csrf'],'first_name'=>'Web','last_name'=>'Student','program_id'=>$programId,'year_level'=>1]);
    expect_login($response['location'] === '/student/student_dashboard.php', 'HTTP completed registration redirects to student dashboard');
    $response = student_http($httpBase, '/student/student_dashboard.php', $cookies);
    expect_login(str_contains($response['status'], '200') && str_contains($response['body'], 'WEB-001'), 'HTTP authenticated dashboard renders registered profile');
    $cookies = [];
    $response = student_http($httpBase, '/student/student_apply.php', $cookies);
    expect_login($response['location'] === '/student/student_login.php', 'HTTP protected application redirects unauthenticated visitor');
    $response = student_http($httpBase, '/student/student_login.php', $cookies);
    $csrf = $response['csrf']; $oldCookie = $cookies['EVSUPETITION'];
    $response = student_http($httpBase, '/student/student_login.php', $cookies, ['csrf'=>$csrf,'action'=>'login','student_number'=>'WEB-001','password'=>'incorrect']);
    expect_login(str_contains($response['body'], 'Invalid Student ID Number or password') && !str_contains($response['body'], 'value="incorrect"'), 'HTTP invalid login shows safe error without echoing password');
    $response = student_http($httpBase, '/student/student_login.php', $cookies, ['csrf'=>$csrf,'action'=>'login','student_number'=>'WEB-001','password'=>$newPassword]);
    expect_login($response['location'] === '/student/student_apply.php' && $cookies['EVSUPETITION'] !== $oldCookie, 'HTTP password login rotates session and preserves application redirect');
    require __DIR__ . '/student_password_reset_http_checks.php';
} finally {
    if (is_resource($httpProcess)) { proc_terminate($httpProcess); proc_close($httpProcess); }
    putenv('APP_URL='.$oldAppUrl); putenv('SESSION_SECURE='.$oldSecure);
}
