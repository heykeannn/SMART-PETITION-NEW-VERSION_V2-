<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/config.php';
$checks=0;
function check(bool $ok,string $label): void { global $checks; if(!$ok) throw new RuntimeException($label); $checks++; echo "PASS: $label\n"; }
$db='evsu_instructor_int_'.bin2hex(random_bytes(6));
try {
    $user=env('LOGIN_TEST_DB_USERNAME',env('DB_USERNAME'));
    $pass=env('LOGIN_TEST_DB_PASSWORD',env('LOGIN_TEST_DB_USERNAME')!==''?'':env('DB_PASSWORD'));
    $server=new PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';charset=utf8mb4',$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE '.$db);
    putenv('DB_DATABASE='.$db); putenv('DB_USERNAME='.$user); putenv('DB_PASSWORD='.$pass);
    $sql=str_replace('evsu_petition_system',$db,file_get_contents(dirname(__DIR__).'/assets/database/schema/current_schema.sql'));
    foreach(explode(';',preg_replace('/^\s*--.*$/m','',$sql)) as $statement) if(trim($statement)!=='') $server->exec($statement);
    // Full canonical schema already includes migration 15; the migration must be safe to re-run.
    require_once dirname(__DIR__).'/app/bootstrap.php';
    require_once dirname(__DIR__).'/app/department_instructors.php';
    require_once dirname(__DIR__).'/app/group_accounting.php';

    // Migration is idempotent and preserves original instructor values.
    query("INSERT INTO departments VALUES (1,'COMP-DEPT','Computer Department')");
    $migration=file_get_contents(dirname(__DIR__).'/assets/database/migrations/015_faculty_subject_assignments.sql');
    foreach(explode(';',preg_replace('/^\s*--.*$/m','',$migration)) as $statement) if(trim($statement)!=='') query($statement);
    foreach(explode(';',preg_replace('/^\s*--.*$/m','',$migration)) as $statement) if(trim($statement)!=='') query($statement);
    // Simulate rates Accounting configured before migration 016; the migration must preserve them.
    foreach ([['Morpos',480.0],['Aseo',620.0],['Perante',420.0],['Pol',740.0],['Bertulfo',450.0]] as [$last,$rate]) {
        query('UPDATE faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id SET f.hourly_rate=? WHERE e.last_name=?', [$rate,$last]);
    }
    $rateMigration=file_get_contents(dirname(__DIR__).'/assets/database/migrations/016_accounting_instructor_rates.sql');
    foreach([1,2] as $run) foreach(explode(';',preg_replace('/^\s*--.*$/m','',$rateMigration)) as $statement) if(trim($statement)!=='') query($statement);
    $column=query("SELECT IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='faculty_profiles' AND COLUMN_NAME='hourly_rate'")->fetch();
    check($column && $column['IS_NULLABLE']==='YES' && in_array($column['COLUMN_DEFAULT'],[null,'NULL'],true),'Migration 016 permits NULL hourly rates');
    check((int)query('SELECT COUNT(*) FROM schema_versions WHERE version=16')->fetchColumn()===1,'Migration 016 marker is unique after re-run');
    check(query('SELECT department_name FROM departments WHERE department_id=1')->fetchColumn()==='Computer Department','Department ID 1 remains Computer Department');
    check((int)query("SELECT COUNT(*) FROM faculty_profiles")->fetchColumn()===5,'Migration re-run leaves exactly five unique instructors');
    foreach ([['Morpos',480.0],['Aseo',620.0],['Perante',420.0],['Pol',740.0],['Bertulfo',450.0]] as [$last,$rate]) {
        $row=query("SELECT f.hourly_rate FROM faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id WHERE e.last_name=?",[$last])->fetch();
        check($row && (float)$row['hourly_rate']===$rate,"$last rate preserved ($rate)");
    }

    // Dashboard helper uses database records and computes load from assignments.
    query("UPDATE employees SET department_id=1 WHERE employee_id IN (SELECT employee_id FROM faculty_profiles)");
    $loading=department_instructor_loading(1);
    check(count($loading)===5,'Instructor Loading reads five database instructors');
    $fid=(int)query("SELECT e.employee_id FROM employees e JOIN users u ON u.user_id=e.user_id WHERE u.username='morpos.josephjaymel'")->fetchColumn();
    $eligible=eligible_group_instructors(1,1);
    check(count($eligible)===5,'All active department instructors are eligible without qualifications');
    query("INSERT INTO subjects (subject_id,subject_code,subject_name,units,department_id) VALUES (1,'IT 101','Test Subject',3,1)");
    query("INSERT INTO faculty_subjects VALUES (?,1)",[$fid]);
    check(count(eligible_group_instructors(1,1))===1 && count(eligible_group_instructors(1,2))===0,'Subject qualifications filter only the qualified subject');

    // Deactivated instructors disappear from the dropdown.
    query("DELETE FROM faculty_subjects");
    query("UPDATE users SET is_active=0 WHERE username='morpos.josephjaymel'");
    check(count(eligible_group_instructors(1,1))===4 && count(eligible_group_instructors(1,2))===4,'Deactivated instructor is excluded');
    query("UPDATE users SET is_active=1 WHERE username='morpos.josephjaymel'");

    // Assignment persists and Accounting receives the instructor/rate.
    query("INSERT INTO semesters (semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (1,'2026-2027','1st Semester',1,'2026-01-01 00:00:00','2026-12-31 00:00:00')");
    query("INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (1,1,1,1,1)");
    query("INSERT INTO petition_groups (group_id,reference_no,subject_id,semester_id) VALUES (1,'TEST-G-1',1,1)");
    $_SESSION=['user_id'=>100,'auth_version'=>1,'last_seen'=>time(),'csrf'=>'test'];
    query("INSERT INTO users (user_id,email,username,password_hash,role) VALUES (100,'dh@example.test','dh','x','department_head')");
    query("INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (100,'DH1','Head','Test',1)");
    assign_group_instructor(1,$fid);
    check((int)query("SELECT assigned_faculty_id FROM petition_groups WHERE group_id=1")->fetchColumn()===$fid,'Assignment persisted to petition_groups');
    check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='group_instructor_assigned'")->fetchColumn()===1,'Assignment audited');
    $accounting=query("SELECT CONCAT(e.first_name,' ',e.last_name) AS instructor,f.hourly_rate FROM petition_groups g JOIN employees e ON e.employee_id=g.assigned_faculty_id JOIN faculty_profiles f ON f.faculty_id=e.employee_id WHERE g.group_id=1")->fetch();
    check($accounting && (float)$accounting['hourly_rate']===480.0,'Accounting sees assigned instructor profile rate');
    $loading=department_instructor_loading(1);
    $morpos=null; foreach($loading as $r) if((int)$r['employee_id']===$fid) $morpos=$r;
    check($morpos && (int)$morpos['teaching_load']===1 && str_contains($morpos['subjects'],'IT 101'),'Teaching load reflects actual assignment');
    echo "$checks checks passed.\n";
} catch (Throwable $e) {
    echo 'FAIL: '.$e->getMessage()."\n";
    exit(1);
} finally {
    if (isset($server)) $server->exec('DROP DATABASE IF EXISTS '.$db);
}
