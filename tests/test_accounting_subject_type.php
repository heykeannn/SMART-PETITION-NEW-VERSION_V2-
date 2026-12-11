<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/paos.php';
if (!str_starts_with(env('DB_DATABASE'),'evsu_accounting_type_')) throw new RuntimeException('Isolated Accounting database required.');
set_exception_handler(static function(Throwable $e): void { fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL); exit(1); });
$checks=[];
function acct_check(bool $condition,string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks[]=$label; echo 'PASS: '.$label.PHP_EOL;
}
function acct_actor(int $id): void { $_SESSION=['user_id'=>$id,'auth_version'=>1,'last_seen'=>time()]; }
function acct_denied(callable $action,string $message): void {
    try { $action(); } catch(DomainException $e) { acct_check(str_contains($e->getMessage(),$message),'Rejected: '.$message); return; }
    throw new RuntimeException('Expected rejection: '.$message);
}
function acct_historical(): array {
    $document=paos_document(109);
    $versions=query('SELECT * FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$document['paos_id']])->fetchAll();
    $files=[];
    foreach($versions as $v) $files[paos_version_file($v)]=hash_file('sha256',paos_version_file($v));
    return [
        'assessment'=>query('SELECT * FROM group_assessments WHERE group_id=109')->fetch(),
        'fees'=>query('SELECT fa.* FROM fee_assessments fa JOIN petitions p USING(petition_id) WHERE p.group_id=109 ORDER BY assessment_id')->fetchAll(),
        'document'=>$document,'versions'=>$versions,'files'=>$files,
    ];
}
$directory=$argv[2] ?? '';
if (!is_dir($directory)) throw new RuntimeException('Protected evidence directory required.');
if (($argv[1] ?? '')==='seed') {
    if (query('SELECT COUNT(*) FROM users')->fetchColumn()) throw new RuntimeException('Seed requires an empty isolated schema.');
    query("INSERT INTO departments(department_id,department_code,department_name) VALUES(1,'TEST-COMP','Synthetic Computer Department')");
    query("INSERT INTO programs(program_id,department_id,program_code,program_name) VALUES(1,1,'TEST-IT','Synthetic IT')");
    query("INSERT INTO semesters(semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES(1,'2026-2027','2nd Semester',1,'2026-01-01','2027-12-31')");
    foreach([[10,'accounting'],[11,'department_head'],[12,'superadmin'],[20,'faculty'],[21,'faculty'],[22,'faculty']] as [$id,$role]) {
        query('INSERT INTO users(user_id,email,username,password_hash,role,is_active) VALUES(?,?,?,?,?,1)',[$id,'synthetic'.$id.'@example.test','synthetic_'.$role.$id,password_hash('AccountingSynthetic!20261203',PASSWORD_DEFAULT),$role]);
        query("INSERT INTO employees(employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES(?,?,?,'Synthetic',?,1)",[$id,$id,'TEST-'.$id,$role]);
    }
    foreach([[20,'620.00'],[21,'200.44'],[22,null]] as [$faculty,$rate]) query("INSERT INTO faculty_profiles(faculty_id,academic_rank,hourly_rate,external_load_count) VALUES(?,'Instructor I',?,0)",[$faculty,$rate]);
    for($id=100;$id<108;$id++) {
        query("INSERT INTO users(user_id,email,username,role,is_active) VALUES(?,?,?,'student',1)",[$id,'synthetic'.$id.'@example.test','synthetic_student'.$id]);
        query("INSERT INTO students(student_id,user_id,student_number,first_name,last_name,program_id,year_level) VALUES(?,?,?,'Synthetic','Petitioner',1,1)",[$id,$id,'SYN-'.$id]);
        query("INSERT INTO student_term_enrollments(student_id,semester_id,verified_at,status) VALUES(?,1,UTC_TIMESTAMP(),'enrolled')",[$id]);
    }
    for($id=100;$id<=109;$id++) {
        $lecture=in_array($id,[103,104,109],true) ? '3.0' : '0.0';
        $lab=$id===103 ? '3.0' : '0.0';
        query('INSERT INTO subjects(subject_id,subject_code,subject_name,units,department_id) VALUES(?,?,?,3,1)',[$id,'SYN-'.$id,'Synthetic Financial Subject '.$id]);
        query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,1)',[$id]);
        query('INSERT INTO program_subject_identities(program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours) VALUES(?,1,?,?,?,3,?,?)',[$id,$id,'SYN-'.$id,'Synthetic Financial Subject '.$id,$lecture,$lab]);
        query('INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES(?,1,1,0,1)',[$id]);
        $faculty=$id===102 ? 21 : ($id===105 ? 22 : 20);
        query("INSERT INTO petition_groups(group_id,reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners,status,assigned_faculty_id,assigned_by,assigned_at) VALUES(?,?,?,?,1,1,'under_review',?,11,UTC_TIMESTAMP())",[$id,'SYN-FIN-G'.$id,$id,$id,$faculty]);
        query("INSERT INTO petition_approvals(group_id,sequence_no,approval_role,approver_id,status,acted_at) VALUES(?,1,'department_head',11,'approved',UTC_TIMESTAMP())",[$id]);
        if($id!==107) for($n=0;$n<($id===102 ? 8 : 1);$n++) {
            $student=100+$n;
            query("INSERT INTO petitions(reference_no,group_id,student_id,subject_id,program_subject_identity_id,semester_id,declared_grade,reason,status) VALUES(?,?,?,?,?,1,'5.00','Synthetic financial test','under_review')",['SYN-FIN-P'.$id.'-'.$student,$id,$student,$id,$id]);
            $petition=(int)db()->lastInsertId();
            query('INSERT INTO petition_group_members(group_id,student_id,petition_id) VALUES(?,?,?)',[$id,$student,$petition]);
        }
    }
    // The schema rejects mismatched group/identity IDs; test a missing program association separately.
    query('DELETE FROM subject_programs WHERE subject_id=108 AND program_id=1');
    acct_actor(11);
    foreach([100,101,102,109] as $id) paos_after_stage($id,1);
    acct_actor(10); save_group_assessment(109,'6'); publish_group_assessment(109);
    file_put_contents($directory.'/historical-synthetic.json',json_encode(acct_historical(),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    acct_check(true,'Isolated schema seeded; existing synthetic published assessment and PAOS fingerprinted');
} elseif (($argv[1] ?? '')==='verify') {
    foreach([[100,'LEC','1.15','12834.00',1],[101,'LAB','1.20','13392.00',1],[102,'LEC','1.15','4149.11',8]] as [$id,$type,$multiplier,$total,$count]) {
        $a=query('SELECT * FROM group_assessments WHERE group_id=?',[$id])->fetch();
        acct_check($a && $a['status']==='issued' && $a['subject_type']===$type && $a['subject_multiplier']===$multiplier && $a['total_amount']===$total && (int)$a['student_count']===$count,'Browser saved and published group '.$id.' exact formula snapshot');
        acct_check($a['rate_amount']===($id===102 ? '200.44' : '620.00') && $a['subject_units']==='3.0' && (int)$a['number_of_weeks']===6 && (int)$a['prepared_by']===10 && $a['prepared_at']!==null,'Persisted rate/units/weeks and Accounting attribution for '.$id);
        $shares=query('SELECT fa.amount FROM fee_assessments fa JOIN petitions p USING(petition_id) WHERE p.group_id=? ORDER BY p.petition_id',[$id])->fetchAll(PDO::FETCH_COLUMN);
        acct_check(count($shares)===$count && array_sum(array_map('money_cents',$shares))===money_cents($total),'Issued allocations sum exactly for '.$id);
        if($id===102) acct_check(array_count_values($shares)===['518.64'=>7,'518.63'=>1],'Remainder cents allocate deterministically');
        $document=paos_document($id);
        acct_check((int)$document['current_version']===2,'Publication generated PAOS V2 for '.$id);
        $versions=query('SELECT * FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$document['paos_id']])->fetchAll();
        $snapshot=json_decode($versions[1]['data_snapshot'],true,512,JSON_THROW_ON_ERROR);
        acct_check($snapshot['finance']['subject_type']===$type && $snapshot['finance']['subject_multiplier']===$multiplier && $snapshot['finance']['total_amount']===$total,'PAOS retains confirmed type, multiplier, and total for '.$id);
        foreach($versions as $v) acct_check(hash_equals($v['sha256'],hash_file('sha256',paos_version_file($v))),'PAOS V'.$v['version_no'].' hash verified for '.$id);
        acct_check((bool)query("SELECT 1 FROM audit_logs WHERE action='assessment_subject_type_confirmed' AND actor_user_id=10 AND entity_id=?",[$id])->fetchColumn(),'Authorized classification audit exists for '.$id);
    }
    acct_actor(10);
    acct_denied(fn()=>assessment_subject_classification(accounting_group(103)),'select Lecture or Laboratory');
    acct_check(assessment_subject_classification(accounting_group(103),'LEC')==='LEC' && assessment_subject_classification(accounting_group(103),'LAB')==='LAB','Mixed subject requires an explicit Accounting classification and accepts LEC or LAB');
    acct_denied(fn()=>save_group_assessment(104,'6','LAB'),'conflicts');
    acct_denied(fn()=>save_group_assessment(105,'6','LEC'),'positive instructor hourly rate');
    acct_denied(fn()=>save_group_assessment(107,'6','LEC'),'eligible petitioners');
    acct_denied(fn()=>save_group_assessment(108,'6','LEC'),'valid exact subject identity');
    foreach(['','0','-1','1.5','65536'] as $weeks) acct_denied(fn()=>save_group_assessment(106,$weeks,'LEC'),'positive whole number of weeks');
    acct_denied(fn()=>assessment_subject_classification(accounting_group(106)),'select Lecture or Laboratory');
    acct_denied(fn()=>save_group_assessment(106,'6','MIXED'),'Select Lecture or Laboratory');
    // The schema rejects stored zero units; also test service validation directly.
    $invalid=accounting_group(106); $invalid['subject_units']='0';
    acct_denied(fn()=>assessment_subject_classification($invalid,'LEC'),'outside the supported range');
    acct_actor(11); acct_denied(fn()=>save_group_assessment(106,'6','LEC'),'not authorized');
    acct_actor(12); acct_denied(fn()=>save_group_assessment(106,'6','LEC'),'not authorized');
    acct_actor(10); acct_denied(fn()=>save_group_assessment(100,'6','LAB'),'Published assessments cannot be changed');
    acct_denied(fn()=>publish_group_assessment(100),'published assessments cannot be published again');
    acct_check((int)query('SELECT COUNT(*) FROM group_assessments WHERE group_id IN (103,105,107,108)')->fetchColumn()===0 && !db()->inTransaction(),'Rejected saves leave no partial assessments or open transactions');
    save_group_assessment(106,'6','LEC');
    save_group_assessment(106,'6','LAB');
    $changed=query('SELECT * FROM group_assessments WHERE group_id=106')->fetch();
    $confirmation=json_decode(query("SELECT details FROM audit_logs WHERE action='assessment_subject_type_confirmed' AND entity_id=106 ORDER BY audit_id DESC LIMIT 1")->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    acct_check($changed['subject_type']==='LAB' && $changed['total_amount']==='13392.00' && $confirmation['previous_type']==='LEC' && $confirmation['subject_type']==='LAB','Explicit Accounting draft classification change persists and audits old/new types');
    acct_check(query('SELECT lecture_hours FROM program_subject_identities WHERE program_subject_identity_id=106')->fetchColumn()==='0.0','Financial selection does not fabricate global lecture hours');
    if(!query('SELECT 1 FROM group_assessments WHERE group_id=104')->fetchColumn()) query("INSERT INTO group_assessments(group_id,faculty_id,rate_basis,rate_amount,curriculum_units,number_of_weeks,subject_type,subject_multiplier,unrounded_total,total_amount,student_count,prepared_by,prepared_at) VALUES(104,20,'hourly',620,3,6,'LEC',1.15,12834,12834,1,10,UTC_TIMESTAMP())");
    save_group_assessment(104,'6');
    $converted=query('SELECT * FROM group_assessments WHERE group_id=104')->fetch();
    acct_check($converted['curriculum_units']===null && $converted['subject_units']==='3.0' && $converted['subject_type']==='LEC','Existing curriculum formula draft converts without conflicting snapshot columns');
    acct_check(acct_historical()===json_decode(file_get_contents($directory.'/historical-synthetic.json'),true,512,JSON_THROW_ON_ERROR),'Existing published assessment, obligations, PAOS revisions and PDFs unchanged');
    query('UPDATE faculty_profiles SET hourly_rate=999.00 WHERE faculty_id=20');
    acct_check(query('SELECT total_amount FROM group_assessments WHERE group_id=100')->fetchColumn()==='12834.00','Future instructor rate changes preserve published snapshot');
    acct_check(acct_historical()===json_decode(file_get_contents($directory.'/historical-synthetic.json'),true,512,JSON_THROW_ON_ERROR),'Historical financial snapshots remain immutable after future rate changes');
    query('UPDATE faculty_profiles SET hourly_rate=620.00 WHERE faculty_id=20');
    file_put_contents($directory.'/service-results.json',json_encode($checks,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
} else throw new RuntimeException('Choose seed or verify.');
echo count($checks).' focused checks passed.'.PHP_EOL;
