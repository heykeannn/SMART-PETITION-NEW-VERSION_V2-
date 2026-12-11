<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/academic_evidence.php';
if(env('DB_DATABASE')!=='evsu_prereq_browser_20261203')throw new RuntimeException('This fixture requires the isolated synthetic database.');
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,get_class($e).': '.$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);});
function prereq_check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo "PASS: $name\n";}
function prereq_denied(callable $fn,string $needle):void{try{$fn();}catch(DomainException $e){prereq_check(str_contains($e->getMessage(),$needle),$needle);return;}throw new RuntimeException('Expected rejection: '.$needle);}
function prereq_actor(string $role):void{$a=query('SELECT user_id,auth_version FROM users WHERE username=?',['synthetic_'.$role])->fetch();$_SESSION=['user_id'=>(int)$a['user_id'],'auth_version'=>(int)$a['auth_version'],'last_seen'=>time()];}
if(!(int)query('SELECT COUNT(*) FROM users')->fetchColumn()){
    query("INSERT INTO departments(department_id,department_code,department_name) VALUES(1,'SYN-IT','Synthetic Information Technology')");
    query("INSERT INTO programs(program_id,department_id,program_code,program_name) VALUES(1,1,'BSIT','Bachelor of Science in Information Technology')");
    query("INSERT INTO semesters(semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES(7,'2023-2024','2nd Semester',1,'2020-01-01','2035-12-31')");
    foreach(['superadmin','department_head','accounting','campus_director','vpaa','university_president','faculty','student','student2'] as $index=>$role){
        $student=str_starts_with($role,'student');
        query('INSERT INTO users(email,username,password_hash,role,is_active,email_verified_at) VALUES(?,?,?,?,1,UTC_TIMESTAMP())',['synthetic_'.$role.'@example.test','synthetic_'.$role,password_hash('SyntheticE2E!20261203',PASSWORD_DEFAULT),$student?'student':$role]);
        $uid=(int)db()->lastInsertId();
        if($student){query('INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES(?,?,?,?,1,2)',[$uid,$role==='student'?'SYNTH-001':'SYNTH-002',$role==='student'?'Synthetic':'Other','Petitioner']);$sid=(int)db()->lastInsertId();query("INSERT INTO student_term_enrollments(student_id,semester_id,status,verified_at) VALUES(?,7,'enrolled',UTC_TIMESTAMP())",[$sid]);query('INSERT INTO student_academic_profiles(student_id) VALUES(?)',[$sid]);}
        else{query('INSERT INTO employees(user_id,employee_number,first_name,last_name,department_id) VALUES(?,?,?,?,1)',[$uid,'SYN-E-'.$index,'Synthetic',ucwords(str_replace('_',' ',$role))]);if($role==='faculty')query("INSERT INTO faculty_profiles(faculty_id,academic_rank,hourly_rate) VALUES(?,'Synthetic Lecturer',200.44)",[(int)db()->lastInsertId()]);}
    }
    foreach([[22,'CCNA 223','Routing and Switching Essentials'],[33,'CCNA 213','Introduction to Networks'],[34,'SYN 101','Synthetic Computing Foundations'],[35,'SYN 102','Synthetic No Prerequisites'],[36,'SYN 103','Synthetic Unconfigured']] as [$id,$code,$title]){
        query('INSERT INTO subjects(subject_id,subject_code,subject_name,units,department_id,is_active) VALUES(?,?,?,3,1,1)',[$id,$code,$title]);
        query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,1)',[$id]);
        query("INSERT INTO program_subject_identities(program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status) VALUES(?,1,?,?,?,3,3,0,'VERIFIED')",[$id,$id,$code,$title]);
        query('INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES(?,7,1,0,1)',[$id]);
    }
    foreach([24,25,26,27,29,30,31,32,33] as $v)query('INSERT IGNORE INTO schema_versions(version) VALUES(?)',[$v]);
    query("INSERT INTO program_subject_prerequisite_reviews(program_id,target_subject_id,review_status,source_reference) VALUES(1,22,'VERIFIED_WITH_PREREQUISITES','Synthetic historical conflicting program review')");$rid=(int)db()->lastInsertId();query('INSERT INTO program_subject_prerequisite_edges(review_id,prerequisite_subject_id) VALUES(?,33)',[$rid]);
    query("INSERT INTO program_subject_identity_prerequisite_reviews(program_subject_identity_id,review_status,source_reference) VALUES(22,'PROPOSED_WITH_PREREQUISITES','Synthetic historical proposal')");$rid=(int)db()->lastInsertId();query('INSERT INTO program_subject_identity_prerequisite_edges(review_id,prerequisite_identity_id) VALUES(?,33)',[$rid]);
}
prereq_actor('superadmin');
prereq_check(petition_submission_schema_ready(),'Migrated schema is ready without migration 028');
$c=program_subject_identity_prerequisite_configuration_for_student(22);
prereq_check($c['configuration_id']===null,'Historical proposed/verified legacy rows are not auto-approved');
save_program_subject_identity_prerequisites(1,22,[],'no');
prereq_check(program_subject_identity_prerequisite_configuration_for_student(22)['review_status']==='VERIFIED_NO_PREREQUISITES','Explicit no-prerequisite save takes effect immediately');
save_program_subject_identity_prerequisites(1,22,[33],'yes');
prereq_check(count(program_subject_identity_prerequisite_configuration_for_student(22)['prerequisites'])===1,'One prerequisite persists without separate confirmation');
save_program_subject_identity_prerequisites(1,22,[33,34],'yes');
prereq_check(count(program_subject_identity_prerequisite_configuration_for_student(22)['prerequisites'])===2,'Multiple prerequisites persist');
prereq_denied(fn()=>save_program_subject_identity_prerequisites(1,22,[33,33],'yes'),'more than once');
prereq_denied(fn()=>save_program_subject_identity_prerequisites(1,22,[22],'yes'),'own prerequisite');
prereq_denied(fn()=>save_program_subject_identity_prerequisites(1,33,[22],'yes'),'circular');
prereq_denied(fn()=>save_program_subject_identity_prerequisites(1,22,[999999],'yes'),'same academic program');
save_program_subject_identity_prerequisites(1,22,[33],'yes');
prereq_check(count(program_subject_identity_prerequisite_configuration_for_student(22)['prerequisites'])===1,'Edit removes one prerequisite');
save_program_subject_identity_prerequisites(1,22,[],'no');
prereq_check(program_subject_identity_prerequisite_configuration_for_student(22)['prerequisites']===[],'All prerequisites can be explicitly removed');
prereq_check(query('SELECT review_status FROM program_subject_identity_prerequisite_reviews WHERE program_subject_identity_id=22')->fetchColumn()==='PROPOSED_WITH_PREREQUISITES','Historical exact-identity proposal preserved');
prereq_check(query('SELECT review_status FROM program_subject_prerequisite_reviews WHERE target_subject_id=22')->fetchColumn()==='VERIFIED_WITH_PREREQUISITES','Historical program decision preserved without runtime authority');
prereq_actor('student');
prereq_denied(fn()=>save_program_subject_identity_prerequisites(1,22,[],'no'),'Only an authorized Super Admin');
$student=profile(current_user());
$offering=petition_application_offering($student,['subject'=>22,'curriculum_subject_id'=>22]);
prereq_check(petition_preliminary_application_eligibility($offering,(int)$student['student_id'])['eligible'],'Explicit no-prerequisite configuration permits preliminary submission');
prereq_check(program_subject_identity_prerequisite_configuration_for_student(36)['configuration_id']===null,'Unconfigured remains distinguishable from explicitly no prerequisites');
$unconfigured=petition_application_offering($student,['subject'=>36,'curriculum_subject_id'=>36]);
prereq_check(!petition_preliminary_application_eligibility($unconfigured,(int)$student['student_id'])['eligible'],'Unconfigured subject stays blocked');
prereq_actor('superadmin');
save_program_subject_identity_prerequisites(1,22,[33,34],'yes');
save_program_subject_identity_prerequisites(1,35,[],'no');
prereq_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='program_subject_prerequisites_configured'")->fetchColumn()>=7,'Every explicit save is audited');
prereq_check((int)query('SELECT COUNT(*) FROM program_subject_prerequisite_configurations WHERE program_subject_identity_id=22')->fetchColumn()>=6,'Configuration versions retained for historical petitions');
echo "Canonical configuration service checks passed; synthetic browser fixtures ready.\n";
