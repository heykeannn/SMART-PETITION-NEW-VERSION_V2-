<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/config.php';
if (($argv[1] ?? '') === 'request') {
    if (!preg_match('/^evsu_instructor_test_[a-f0-9]{12}$/D', env('DB_DATABASE'))) exit(2);
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $_SESSION=['user_id'=>$input['actor'],'auth_version'=>1,'last_seen'=>time(),'csrf'=>'test-csrf'];
    $_SERVER['REQUEST_METHOD']=$input['method'];
    $_POST=$input['post']; $_GET=$input['get'];
    register_shutdown_function(function():void { echo "\nRESULT:".json_encode(['flash'=>$_SESSION['flash']??'', 'status'=>http_response_code(), 'form'=>$_SESSION['instructor_form']??[]]); });
    require dirname(__DIR__).'/department_head/'.($input['page'] ? 'departHead_instructors.php' : 'add_instructor_process.php');
    exit;
}
function instructor_request(int $actor,array $post=[],string $method='POST',bool $page=false,array $get=[]): string {
    $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode(compact('actor','post','method','page','get'))); fclose($pipes[0]);
    $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process)!==0 || $err!=='') throw new RuntimeException('Request failed: '.$err);
    return $out;
}
$checks=0;
function instructor_check(bool $ok,string $label): void {
    global $checks; if (!$ok) throw new RuntimeException($label);
    $checks++; echo "PASS: $label\n";
}
$testDatabase='evsu_instructor_test_'.bin2hex(random_bytes(6)); $created=false; $failed=false;
try {
    $user=env('LOGIN_TEST_DB_USERNAME',env('DB_USERNAME'));
    $password=env('LOGIN_TEST_DB_PASSWORD',env('LOGIN_TEST_DB_USERNAME')!=='' ? '' : env('DB_PASSWORD'));
    $server=new PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';charset=utf8mb4',$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE '.$testDatabase); $created=true;
    putenv('DB_DATABASE='.$testDatabase); putenv('DB_USERNAME='.$user); putenv('DB_PASSWORD='.$password);
    $sql=str_replace('evsu_petition_system',$testDatabase,file_get_contents(dirname(__DIR__).'/assets/database/schema/current_schema.sql'));
    foreach(explode(';',preg_replace('/^\s*--.*$/m','',$sql)) as $statement) if(trim($statement)!=='') $server->exec($statement);
    query("INSERT INTO departments VALUES (1,'ONE','Department One'),(2,'TWO','Department Two')");
    foreach ([1,2] as $id) {
        query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (?,?,?,'unused','department_head')",[$id,'head'.$id.'@example.test','head'.$id]);
        query("INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,'Head','Test',?)",[$id,'HEAD'.$id,$id]);
    }
    $form=['csrf'=>'test-csrf','employee_id'=>'','employee_number'=>'FAC1','first_name'=>'Test','last_name'=>'Faculty','email'=>'faculty@example.test','username'=>'faculty','password'=>'InitialTest!123','academic_rank'=>'Instructor I','current_load'=>'2','department_id'=>'2'];
    instructor_check(str_contains(instructor_request(1,[],'GET'),'POST required'), 'GET cannot create an instructor');
    instructor_check(str_contains(instructor_request(1,[]),'form expired'), 'Missing CSRF rejected');
    $weak=$form; $weak['password']='short';
    $response=instructor_request(1,$weak);
    instructor_check(str_contains($response,'12-72') && !str_contains($response,'short'), 'Weak password rejected and not retained');
    $rateAttack=$form; $rateAttack['hourly_rate']='450.25';
    instructor_check(str_contains(instructor_request(1,$rateAttack),'Only Super Admin'), 'Department Head rate POST rejected');
    instructor_check((int)query('SELECT COUNT(*) FROM users')->fetchColumn()===2, 'Rejected rate POST creates no instructor');
    instructor_check(str_contains(instructor_request(1,$form),'saved successfully'), 'Add endpoint saves instructor');
    $row=query("SELECT u.*,e.employee_id,e.department_id,f.hourly_rate,f.external_load_count FROM users u JOIN employees e ON e.user_id=u.user_id JOIN faculty_profiles f ON f.faculty_id=e.employee_id WHERE u.username='faculty'")->fetch();
    instructor_check($row && (int)$row['department_id']===1 && $row['role']==='faculty', 'Submitted department ignored; faculty belongs to acting head department');
    instructor_check(password_verify($form['password'],$row['password_hash']) && (int)$row['must_change_password']===1, 'Password hashed; first-login change required');
    instructor_check($row && $row['hourly_rate']===null && (int)$row['external_load_count']===2, 'Rank/load saved; hourly rate left for Super Admin');
    $page=instructor_request(1,[],'GET',true);
    instructor_check(str_contains($page,'Test Faculty') && str_contains($page,'Not Set') && str_contains($page,'Department One') && !str_contains($page,'name="hourly_rate"'), 'Instructor list renders read-only Not Set rate');
    instructor_check(!str_contains(instructor_request(2,[],'GET',true),'Test Faculty'), 'Other department cannot list instructor');
    $duplicate=$form; $duplicate['email']='different@example.test'; $duplicate['username']='different';
    instructor_check(str_contains(instructor_request(1,$duplicate),'already exists'), 'Duplicate employee number gives usable error');
    instructor_check((int)query('SELECT COUNT(*) FROM users')->fetchColumn()===3, 'Duplicate creation rolls back account insertion');
    $edit=$form; $edit['employee_id']=(string)$row['employee_id']; unset($edit['password']);
    instructor_check(str_contains(instructor_request(2,$edit),'not found in your department'), 'Cross-department edit blocked');
    instructor_check(str_contains(instructor_request(2,[],'GET',true,['edit'=>$row['employee_id']]),'not found in your department'), 'Cross-department edit form blocked');
    $rateEdit=$edit; $rateEdit['hourly_rate']='500.50';
    instructor_check(str_contains(instructor_request(1,$rateEdit),'Only Super Admin'), 'Department Head cannot update rate through edit POST');
    instructor_check(query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?',[$row['employee_id']])->fetchColumn()===null, 'Rejected rate edit leaves rate unconfigured');
    instructor_check(str_contains(instructor_request(1,$edit),'saved successfully'), 'Own-department edit succeeds');
    instructor_check(query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?',[$row['employee_id']])->fetchColumn()===null, 'Editing preserves Super Admin-managed rate');
    instructor_check(query('SELECT password_hash FROM users WHERE user_id=?',[$row['user_id']])->fetchColumn()===$row['password_hash'], 'Editing preserves account password');
    query('UPDATE users SET must_change_password=0,auth_version=1 WHERE user_id=?',[$row['user_id']]);
    instructor_check(str_contains(instructor_request((int)$row['user_id'],$form),'do not have access'), 'Faculty cannot use department-head endpoint');
    $editPage=instructor_request(1,[],'GET',true,['edit'=>$row['employee_id']]);
    instructor_check(str_contains($editPage,'Edit Instructor') && str_contains($editPage,'Not Set') && !str_contains($editPage,'name="hourly_rate"') && !str_contains($editPage,'name="password"'), 'Edit form has no rate or password field and shows Not Set');
    instructor_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='department_instructor_saved'")->fetchColumn()===2, 'Create and update audited');
} catch(Throwable $error) { $failed=true; fwrite(STDERR,'FAIL: '.$error->getMessage()."\n"); }
finally { if($created) { db(true); $server->exec('DROP DATABASE '.$testDatabase); } }
echo "$checks checks passed; isolated test database removed.\n";
exit($failed ? 1 : 0);
