<?php
declare(strict_types=1);
// Dedicated short-lived account only. Never use a real student's session or credentials.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
$uid = null; $server = null;
$dir = sys_get_temp_dir() . '/evsu_settings_' . bin2hex(random_bytes(8));
mkdir($dir,0700);
function settings_http_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS: '.$label.PHP_EOL;
}
function settings_request(string $base, string $path, string $cookie, ?array $fields=null): array {
    $headers = "Connection: close\r\nCookie: EVSUPETITION=".$cookie."\r\n";
    if ($fields!==null) $headers .= "Content-Type: application/x-www-form-urlencoded\r\n";
    $context=stream_context_create(['http'=>['method'=>$fields===null?'GET':'POST','header'=>$headers,'content'=>$fields===null?'':http_build_query($fields),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
    $body=file_get_contents($base.$path,false,$context);
    return [$http_response_header[0]??'', $body?:''];
}
try {
    $suffix=bin2hex(random_bytes(6));
    $program=query('SELECT program_id FROM programs WHERE is_active=1 LIMIT 1')->fetchColumn();
    query("INSERT INTO users(email,role) VALUES (?,'student')", ['settings-http-'.$suffix.'@example.test']);
    $uid=(int)db()->lastInsertId();
    query('INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,?,?,?,?,3)',[$uid,'HTTP-'.$suffix,'Http','Fixture',$program]);
    session_save_path($dir); session_name('EVSUPETITION'); session_id(bin2hex(random_bytes(16))); session_start();
    $cookie=session_id(); $csrf=bin2hex(random_bytes(32));
    $_SESSION=['user_id'=>$uid,'auth_version'=>1,'last_seen'=>time(),'csrf'=>$csrf]; session_write_close();
    $listener=stream_socket_server('tcp://127.0.0.1:0');
    $address=stream_socket_get_name($listener,false); fclose($listener);
    $base='http://'.$address;
    putenv('APP_URL='.$base); putenv('SESSION_SECURE=0');
    $server=proc_open([PHP_BINARY,'-d','session.save_path='.$dir,'-S',$address,'-t',dirname(__DIR__)],[['pipe','r'],['file',$dir.'/server.log','a'],['file',$dir.'/server.log','a']],$pipes);
    if (!is_resource($server)) throw new RuntimeException('Test server failed to start.');
    fclose($pipes[0]);
    for ($i=0;$i<50;$i++) { $socket=@stream_socket_client('tcp://'.$address,$errno,$error,0.1); if ($socket) { fclose($socket); break; } usleep(100000); }
    [$status,$html]=settings_request($base,'/student/student_settings.php',$cookie);
    settings_http_check(str_contains($status,'200') && str_contains($html,'value="3" selected'), 'Authenticated Settings GET populates Year 3');
    $fields=['csrf'=>$csrf,'first_name'=>'Http Updated','last_name'=>'Fixture','middle_name'=>'','year_level'=>'2','user_id'=>'1','student_id'=>'1'];
    [$status]=settings_request($base,'/student/student_settings.php',$cookie,array_replace($fields,['csrf'=>'bad']));
    settings_http_check(str_contains($status,'419'), 'Missing/invalid CSRF rejected over HTTP');
    [$status]=settings_request($base,'/student/student_settings.php',$cookie,$fields);
    settings_http_check(str_contains($status,'303'), 'Save Changes posts successfully and redirects');
    [$status,$html]=settings_request($base,'/student/student_settings.php',$cookie);
    settings_http_check(str_contains($html,'value="2" selected') && str_contains($html,'Your profile changes have been saved.'), 'Refresh persists Year 2 and shows success');
    [$status,$html]=settings_request($base,'/student/student_profile.php',$cookie);
    settings_http_check(str_contains($status,'200') && str_contains($html,'value="Year 2"'), 'My Profile immediately displays Year 2');
    [$status,$html]=settings_request($base,'/student/student_dashboard.php',$cookie);
    settings_http_check(str_contains($status,'200') && str_contains($html,'/ Year 2'), 'Dashboard immediately displays Year 2');
    [$status,$html]=settings_request($base,'/student/student_apply.php',$cookie);
    settings_http_check(str_contains($status,'200') && str_contains($html,'Your enrollment is pending verification.'), 'Apply preserves enrollment requirement and explains missing subjects');
    [$status,$html]=settings_request($base,'/student/student_settings.php',$cookie,array_replace($fields,['year_level'=>'5']));
    settings_http_check(str_contains($status,'200') && str_contains($html,'Select a year level from 1st to 4th Year.'), 'Invalid year returns visible validation error');
    settings_http_check((int)query('SELECT year_level FROM students WHERE user_id=?',[$uid])->fetchColumn()===2, 'Rejected POST does not change saved year');
    [$status]=settings_request($base,'/student/student_settings.php','');
    settings_http_check(str_contains($status,'303'), 'Unauthenticated Settings GET redirects to login');
    $log=file_get_contents($dir.'/server.log');
    settings_http_check(!preg_match('/PHP (Warning|Fatal|Parse)|EVSU request failed/', $log), 'No PHP server errors during HTTP flow');
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if ($uid!==null) {
        query('DELETE FROM audit_logs WHERE actor_user_id=?',[$uid]);
        query('DELETE FROM students WHERE user_id=?',[$uid]);
        query('DELETE FROM users WHERE user_id=?',[$uid]);
    }
    foreach (glob($dir.'/*') as $file) if (is_file($file)) unlink($file);
    rmdir($dir);
}
echo "HTTP checks complete; temporary account and sessions removed.\n";
