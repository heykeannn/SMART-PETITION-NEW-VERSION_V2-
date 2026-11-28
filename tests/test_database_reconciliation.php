<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/database_schema.php';
require_once dirname(__DIR__).'/app/academic_setup.php';
// Child requests exercise the actual protected page and POST controller.
if (($argv[1] ?? '') === 'request') {
    if (!preg_match('/^evsu_reconcile_test_[a-f0-9]{12}$/D', env('DB_DATABASE'))) exit(2);
    $request=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $_SERVER['REQUEST_METHOD']=$request['method'] ?? 'GET';
    $_SERVER['SCRIPT_NAME']='/superadmin/management.php';
    $_SESSION=array_merge(['user_id'=>$request['actor'], 'auth_version'=>$request['version'] ?? 1,'last_seen'=>time(),'csrf'=>'fixture-csrf'], $request['session'] ?? []);
    $_GET=['section'=>$request['section'] ?? 'users'];
    $_POST=$request['post'] ?? [];
    array_walk_recursive($_POST, static function (&$value): void { $value=(string)$value; });
    register_shutdown_function(function():void {
        echo "\nRESULT:".json_encode(['flash'=>$_SESSION['flash'] ?? '', 'status'=>http_response_code()]);
    });
    require dirname(__DIR__).'/superadmin/'.(($request['action'] ?? false) ? 'management_action.php' : 'management.php');
    exit;
}
$testDatabase='evsu_reconcile_test_'.bin2hex(random_bytes(6));
$testUser=env('LOGIN_TEST_DB_USERNAME',env('DB_USERNAME'));
$testPassword=env('LOGIN_TEST_DB_PASSWORD',env('LOGIN_TEST_DB_USERNAME') !== '' ? '' : env('DB_PASSWORD'));
$server=new PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';charset=utf8mb4',$testUser,$testPassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$created=false; $failed=false; $checks=0;
function check(bool $ok,string $label):void { global $checks; if (!$ok) throw new RuntimeException($label); $checks++; echo "PASS: {$label}\n"; }
function request_test(int $actor,array $post=[],string $section='users',string $method='POST',bool $action=true,array $session=[]):string {
    $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode(compact('actor','post','section','method','action','session'))); fclose($pipes[0]);
    $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    $exit=proc_close($process);
    if ($exit !== 0 || ($err !== '' && trim($err) !== 'Management action failed: PDOException')) throw new RuntimeException('Request failed: '.$err);
    return $out;
}
try {
    $server->exec('CREATE DATABASE '.$testDatabase.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $created=true;
    putenv('DB_DATABASE='.$testDatabase); putenv('DB_USERNAME='.$testUser); putenv('DB_PASSWORD='.$testPassword); putenv('APP_ENV=test');
    $sql=str_replace('evsu_petition_system',$testDatabase,file_get_contents(dirname(__DIR__).'/assets/database/schema/current_schema.sql'));
    // Reproduce the dump before group accounting was installed.
    $sql = explode('-- Incremental additions only.', $sql, 2)[0];
    foreach(explode(';',preg_replace('/^--.*$/m','',$sql)) as $stmt) if(trim($stmt)!=='') $server->exec($stmt);
    $repair = file_get_contents(dirname(__DIR__).'/assets/database/migrations/008_petition_group_assessment_repair.sql');
    $repairStatements = explode(';', preg_replace('/^--.*$/m', '', $repair));
    foreach ($repairStatements as $stmt) if (trim($stmt) !== '') db()->exec($stmt);
    foreach ($repairStatements as $stmt) if (trim($stmt) !== '') db()->exec($stmt);
    check((int)query('SELECT COUNT(*) FROM schema_versions WHERE version=8')->fetchColumn() === 1, 'Repair rerun records version 8 once');
    foreach ([['petition_groups','fk_group_faculty','assigned_faculty_id','faculty_profiles','faculty_id'],
              ['fee_assessments','fk_fee_group_assessment','group_assessment_id','group_assessments','group_assessment_id']] as $fk) {
        check((int)query('SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=? AND COLUMN_NAME=? AND REFERENCED_TABLE_NAME=? AND REFERENCED_COLUMN_NAME=?', $fk)->fetchColumn() === 1, 'Repair installs correct foreign key '.$fk[1]);
    }
    db()->exec('DROP TABLE official_student_roster');
    $rosterMigration=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/assets/database/migrations/009_official_student_roster.sql'));
    foreach(explode(';',$rosterMigration) as $stmt) if(trim($stmt)!=='') db()->exec($stmt);
    foreach(explode(';',$rosterMigration) as $stmt) if(trim($stmt)!=='') db()->exec($stmt);
    check(official_roster_table_exists() && (int)query('SELECT COUNT(*) FROM schema_versions WHERE version=9')->fetchColumn()===1,'Roster migration creates its table and reruns safely');
    validate_database_schema(db()); check(true,'Fresh install has complete version-3 schema');
    query("INSERT INTO users (email,username,password_hash,role) VALUES ('admin@example.test','testadmin',?,'superadmin')",[password_hash('TestPassword!123',PASSWORD_DEFAULT)]);
    $admin=(int)db()->lastInsertId();
    query("INSERT INTO employees (user_id,employee_number,first_name,last_name) VALUES (?,'ADMIN','Test','Admin')",[$admin]);
    foreach(['users','subjects','instructors','academic'] as $section) {
        $html=request_test($admin,[],$section,'GET',false);
        check(str_contains($html,'</html>') && !str_contains($html,'temporarily unavailable'),'Management page renders: '.$section);
    }
    check(str_contains(request_test($admin,[],'users','GET'),'POST required'),'Mutation endpoint rejects GET');
    check(str_contains(request_test($admin,['action'=>'save_department']),'form expired'),'Mutation endpoint rejects missing CSRF');
    $post=['csrf'=>'fixture-csrf','action'=>'save_department','department_code'=>'TEST','department_name'=>'Test Department'];
    request_test($admin,$post);
    $dept=(int)query("SELECT department_id FROM departments WHERE department_code='TEST'")->fetchColumn(); check($dept>0,'Department saved');
    request_test($admin,['csrf'=>'fixture-csrf','action'=>'save_program','department_id'=>$dept,'program_code'=>'TEST-P','program_name'=>'Test Program']);
    $program=(int)query("SELECT program_id FROM programs WHERE program_code='TEST-P'")->fetchColumn(); check($program>0,'Program saved');
    $subject=['csrf'=>'fixture-csrf','action'=>'save_subject','department_id'=>$dept,'program_id'=>$program,'subject_code'=>'TEST-S','subject_name'=>'Test Subject','units'=>'3.5'];
    request_test($admin,$subject);
    $sid=(int)query("SELECT subject_id FROM subjects WHERE subject_code='TEST-S'")->fetchColumn(); check($sid>0,'Subject and program mapping saved');
    $instructor=['csrf'=>'fixture-csrf','action'=>'save_instructor','email'=>'faculty@example.test','username'=>'facultytest','employee_number'=>'FAC','first_name'=>'Test','last_name'=>'Faculty','department_id'=>$dept,'academic_rank'=>'Instructor I','external_load_count'=>'2','password'=>'TestPassword!123'];
    request_test($admin,$instructor);
    $faculty=query("SELECT u.user_id,e.employee_id,u.must_change_password FROM users u JOIN employees e ON e.user_id=u.user_id JOIN faculty_profiles f ON f.faculty_id=e.employee_id WHERE u.username='facultytest'")->fetch();
    check((bool)$faculty && (int)$faculty['must_change_password']===1,'Faculty identity and profile created atomically; password change required');
    check(query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?',[$faculty['employee_id']])->fetchColumn()===null,'Super Admin instructor creation leaves hourly rate unconfigured');
    $rateAttack=$instructor; $rateAttack['hourly_rate']='999.99';
    request_test($admin,$rateAttack);
    check(query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?',[$faculty['employee_id']])->fetchColumn()===null,'Super Admin rate POST rejected');
    request_test($admin,$instructor);
    check((int)query('SELECT COUNT(*) FROM faculty_profiles')->fetchColumn()===1,'Duplicate instructor does not create partial profile');
    $weak=$instructor; $weak['username']='weak'; $weak['email']='weak@example.test'; $weak['password']='short';
    request_test($admin,$weak); check((int)query("SELECT COUNT(*) FROM users WHERE username='weak'")->fetchColumn()===0,'Weak password rejected');
    $attack=$instructor; $attack['employee_id']=1;
    request_test($admin,$attack); check(query('SELECT role FROM users WHERE user_id=?',[$admin])->fetchColumn()==='superadmin','Instructor update cannot convert administrator');
    // Authorized faculty still cannot access system-admin mutation handler.
    query('UPDATE users SET must_change_password=0 WHERE user_id=?',[$faculty['user_id']]);
    check(str_contains(request_test((int)$faculty['user_id'],$post),'do not have access'),'Non-admin cannot mutate management records');
    query("INSERT INTO semesters (academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES ('2026-2027','1st Semester',1,'2026-01-01','2027-01-01')");
    $term=(int)db()->lastInsertId();
    query('INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered) VALUES (?,?,1,0)',[$sid,$term]);
    request_test($admin,['csrf'=>'fixture-csrf','action'=>'delete_subject','subject_id'=>$sid]);
    check((int)query('SELECT COUNT(*) FROM subject_programs WHERE subject_id=?',[$sid])->fetchColumn()===1,'Referenced subject deletion preserves mappings');
    query("INSERT INTO users (email,role) VALUES ('student@example.test','student')"); $suid=(int)db()->lastInsertId();
    query("INSERT INTO students (user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,'STU','Test','Student',?,1)",[$suid,$program]); $student=(int)db()->lastInsertId();
    query('INSERT INTO student_term_enrollments (student_id,semester_id,verified_at) VALUES (?,?,UTC_TIMESTAMP())',[$student,$term]);
    $academicPost=['csrf'=>'fixture-csrf','section'=>'academic_setup','action'=>'save_semester','academic_year'=>'2090-2091','semester'=>'2nd Semester','is_active'=>'1','petition_open_at'=>gmdate('Y-m-d\TH:i',time()-3600),'petition_close_at'=>gmdate('Y-m-d\TH:i',time()+86400)];
    $semesterResponse=request_test($admin,$academicPost,'academic_setup');
    $managedTerm=(int)query("SELECT semester_id FROM semesters WHERE academic_year='2090-2091' AND semester='2nd Semester'")->fetchColumn();
    check($managedTerm>0,'Academic Setup creates a semester without SQL');
    check(str_contains($semesterResponse,'Activate it when the petition window is ready'),'New semesters start inactive');
    $toggleResponse=request_test($admin,['csrf'=>'fixture-csrf','section'=>'academic_setup','action'=>'toggle_semester','semester_id'=>$managedTerm],'academic_setup');
    check(str_contains($toggleResponse,'overlaps another active semester'),'Activating an overlapping semester warns about active petition windows');
    $invalidTerm=$academicPost; $invalidTerm['academic_year']='2091-2092'; $invalidTerm['petition_close_at']=$invalidTerm['petition_open_at'];
    request_test($admin,$invalidTerm,'academic_setup');
    check(!query("SELECT 1 FROM semesters WHERE academic_year='2091-2092'")->fetchColumn(),'Academic Setup rejects an invalid petition window');
    request_test($admin,['csrf'=>'fixture-csrf','section'=>'academic_setup','action'=>'save_offerings','semester_id'=>$managedTerm,'accepts_petitions'=>[$sid=>'1'],'is_regular_offered'=>[]],'academic_setup');
    $offering=query('SELECT accepts_petitions,is_regular_offered FROM subject_offerings WHERE subject_id=? AND semester_id=?',[$sid,$managedTerm])->fetch();
    check((int)$offering['accepts_petitions']===1 && (int)$offering['is_regular_offered']===0,'Academic Setup saves exact subject offering flags');
    request_test($admin,['csrf'=>'fixture-csrf','section'=>'academic_setup','action'=>'save_enrollment','student_id'=>$student,'semester_id'=>$managedTerm,'program_id'=>$program,'year_level'=>'2'],'academic_setup');
    check((bool)query("SELECT 1 FROM student_term_enrollments WHERE student_id=? AND semester_id=? AND status='enrolled'",[$student,$managedTerm])->fetchColumn(),'Academic Setup saves a verified student enrollment');
    require_once dirname(__DIR__).'/app/petitions.php';
    $studentProfile=query('SELECT * FROM students WHERE student_id=?',[$student])->fetch();
    check(count(array_filter(available_offerings($studentProfile),fn($row)=>(int)$row['subject_id']===$sid && (int)$row['semester_id']===$managedTerm))===1,'Enrolled student sees petitionable subject');
    query("INSERT INTO users (email,role) VALUES ('unenrolled@example.test','student')"); $unregisteredEnrollmentUser=(int)db()->lastInsertId();
    query("INSERT INTO students (user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,'NO-ENROLL','Not','Enrolled',?,1)",[$unregisteredEnrollmentUser,$program]);
    $unenrolledProfile=query("SELECT * FROM students WHERE student_number='NO-ENROLL'")->fetch();
    check(count(available_offerings($unenrolledProfile))===0,'Student without term enrollment sees no petition subjects');
    query("INSERT INTO users (email,role) VALUES ('csv-student@example.test','student')"); $csvUser=(int)db()->lastInsertId();
    query("INSERT INTO students (user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,'CSV-STU','CSV','Student',?,1)",[$csvUser,$program]);
    $csvStudent=(int)db()->lastInsertId();
    $csv=tempnam(sys_get_temp_dir(),'evsu-csv-');
    file_put_contents($csv,"student_number,semester,year_level,program_code\nCSV-STU,2090-2091|2nd Semester,3,TEST-P\nMISSING,2090-2091|2nd Semester,1,TEST-P\n");
    $csvRows=parse_enrollment_csv($csv,filesize($csv)); unlink($csv);
    check(empty($csvRows[0]['errors']) && in_array('Student is not registered yet.',$csvRows[1]['errors'],true),'CSV preview validates rows and reports unregistered students');
    check(!query('SELECT 1 FROM student_term_enrollments WHERE student_id=? AND semester_id=?',[$csvStudent,$managedTerm])->fetchColumn(),'CSV preview saves nothing before confirmation');
    $previewToken=bin2hex(random_bytes(16));
    request_test($admin,['csrf'=>'fixture-csrf','section'=>'academic_setup','action'=>'confirm_enrollment_csv','preview_token'=>$previewToken],'academic_setup','POST',true,
        ['enrollment_csv_preview'=>['token'=>$previewToken,'created_at'=>time(),'rows'=>$csvRows]]);
    check((bool)query('SELECT 1 FROM student_term_enrollments WHERE student_id=? AND semester_id=?',[$csvStudent,$managedTerm])->fetchColumn()
        && !query("SELECT 1 FROM students WHERE student_number='MISSING'")->fetchColumn(),'CSV confirmation saves valid rows only and creates no missing student account');
    $academicHtml=request_test($admin,[],'academic_setup','GET',false);
    check(str_contains($academicHtml,'Academic Setup') && str_contains($academicHtml,'CSV Enrollment Import'),'Academic Setup page renders for administrator');
    check(str_contains(request_test((int)$faculty['user_id'],[],'academic_setup','GET',false),'do not have access'),'Non-admin cannot open Academic Setup page');
    check(str_contains(request_test((int)$faculty['user_id'],['csrf'=>'fixture-csrf','section'=>'academic_setup','action'=>'toggle_semester','semester_id'=>$managedTerm],'academic_setup'),'do not have access'),'Non-admin cannot invoke Academic Setup actions');
    query("INSERT INTO petition_groups (reference_no,subject_id,semester_id,min_petitioners) VALUES ('TEST-G',?,?,1)",[$sid,$term]); $group=(int)db()->lastInsertId();
    query("INSERT INTO petitions (reference_no,group_id,student_id,subject_id,semester_id,declared_grade) VALUES ('TEST-P',?,?,?,?,'5.00')",[$group,$student,$sid,$term]); $petition=(int)db()->lastInsertId();
    query('INSERT INTO petition_group_members (group_id,student_id,petition_id) VALUES (?,?,?)',[$group,$student,$petition]);
    query("INSERT INTO fee_assessments (petition_id,amount,status,issued_by,issued_at) VALUES (?,100,'issued',1,UTC_TIMESTAMP())",[$petition]); $assessment=(int)db()->lastInsertId();
    query("INSERT INTO payments (assessment_id,amount,provider,provider_transaction_id,idempotency_key,status,paid_at,verified_at) VALUES (?,100,'test','TX1','TEST-KEY','paid',UTC_TIMESTAMP(),UTC_TIMESTAMP())",[$assessment]);
    require_once dirname(__DIR__).'/app/auth.php'; require_once dirname(__DIR__).'/app/petitions.php';
    check(count(student_petitions($student))===1 && count(department_groups($dept))===1,'Petition/student/department queries remain compatible');
    check((float)student_assessments($student)[0]['paid_amount']===100.0,'Assessment and payment balance query remains compatible');
    $beforeRepair = [];
    foreach (['users','petitions','petition_groups','fee_assessments','payments'] as $table) $beforeRepair[$table] = query('SELECT * FROM '.$table)->fetchAll();
    foreach ($repairStatements as $stmt) if (trim($stmt) !== '') db()->exec($stmt);
    foreach ($beforeRepair as $table=>$rows) check($rows === query('SELECT * FROM '.$table)->fetchAll(), 'Repair preserves existing '.$table);
    check(accounting_groups() === [], 'Accounting group query works after repair');
    $_SESSION = ['user_id'=>$suid, 'auth_version'=>1, 'last_seen'=>time()];
    check(current_user() !== null, 'Authenticated student session recognized');
    query('UPDATE users SET auth_version=auth_version+1 WHERE user_id=?', [$suid]);
    check(current_user() === null, 'Student session invalidated by session version');
} catch(Throwable $error) { $failed=true; fwrite(STDERR,'FAIL: '.$error->getMessage()."\n"); }
finally { if($created) $server->exec('DROP DATABASE '.$testDatabase); }
echo "{$checks} checks passed; isolated test database removed.\n";
exit($failed ? 1 : 0);
