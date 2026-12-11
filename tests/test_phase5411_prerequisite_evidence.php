<?php
declare(strict_types=1);

// Destructive writes are allowed only inside the newly created, schema-only clone.
$phase5411TestDb = getenv('PHASE5411_TEST_DB') ?: 'evsu_test_phase5411_20261130';
putenv('DB_HOST=localhost');
putenv('DB_PORT=3306');
putenv('DB_DATABASE=' . $phase5411TestDb);
putenv('DB_USERNAME=root');
putenv('DB_PASSWORD=');
putenv('ACADEMIC_FOUNDATION_VERIFIER_ROLES=department_head');
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/academic_evidence.php';
set_exception_handler(static function(Throwable $error):void {
    fwrite(STDERR,get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
});

$dbName = (string)query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== $phase5411TestDb || $dbName === 'evsu_petition_system') {
    throw new RuntimeException('Refusing test writes: database connection is not the isolated Phase 5.4.1.1 clone.');
}
if ((int)query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=? AND table_name=?', [$dbName,'schema_versions'])->fetchColumn() !== 1) {
    throw new RuntimeException('The isolated clone is missing schema_versions.');
}
query('INSERT IGNORE INTO schema_versions(version) VALUES(24)');
if ((int)query('SELECT COUNT(*) FROM schema_versions WHERE version=24')->fetchColumn() !== 1) {
    throw new RuntimeException('Isolated test schema marker is not version 24.');
}

function phase5411_assert(bool $condition, string $name): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    echo "PASS: {$name}\n";
}

function phase5411_review_as(int $userId, int $authVersion, int $proofId, string $decision, string $outcome = ''): void {
    $_SESSION = ['user_id'=>$userId,'auth_version'=>$authVersion,'last_seen'=>time()];
    academic_evidence_review($proofId,$decision,'Synthetic Phase 5.4.1.1 test review.',$outcome);
}

function phase5411_pending_proof(int $studentId, int $subjectId, string $suffix): array {
    query("INSERT INTO academic_proofs(student_id,storage_key,original_filename,mime_type,file_size,sha256,verification_status,evidence_purpose)
        VALUES(?,?,?,'application/pdf',12,?,'pending','subject_record')",
        [$studentId,'phase5411-'.$suffix.'.pdf','synthetic-'.$suffix.'.pdf',hash('sha256',$suffix)]);
    $proofId=(int)db()->lastInsertId();
    query("INSERT INTO student_subject_records(student_id,curriculum_subject_id,completion_status,verification_status,verification_source)
        VALUES(?,?,'not_started','pending','manual')",[$studentId,$subjectId]);
    $recordId=(int)db()->lastInsertId();
    query('INSERT INTO academic_proof_records(proof_id,record_id) VALUES(?,?)',[$proofId,$recordId]);
    return ['proof_id'=>$proofId,'record_id'=>$recordId];
}

function phase5411_expect_denied(callable $operation, string $name): void {
    $denied=false;
    try { $operation(); } catch (DomainException) { $denied=true; }
    phase5411_assert($denied,$name);
}

$departmentCode='TST5411';
query('INSERT INTO departments(department_code,department_name) VALUES(?,?)',[$departmentCode,'Synthetic Phase 5.4.1.1']);
$departmentId=(int)db()->lastInsertId();
query('INSERT INTO programs(department_id,program_code,program_name,category) VALUES(?,?,?,?)',[$departmentId,'P5411','Synthetic BSIT Validation','Test']);
$programId=(int)db()->lastInsertId();

$studentPassword='Synthetic5411!Student';
query('INSERT INTO users(email,username,password_hash,role,is_active,email_verified_at) VALUES(?,?,?,\'student\',1,UTC_TIMESTAMP())',
    ['phase5411.student@example.invalid','phase5411.student',password_hash($studentPassword,PASSWORD_DEFAULT)]);
$studentUserId=(int)db()->lastInsertId();
query('INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES(?,?,?,?,?,?)',
    [$studentUserId,'SYN5411-001','Synthetic','Student',$programId,3]);
$studentId=(int)db()->lastInsertId();
query('INSERT INTO users(email,username,password_hash,role,is_active) VALUES(?,?,?,\'department_head\',1)',
    ['phase5411.reviewer@example.invalid','phase5411.reviewer',password_hash('Synthetic5411!Reviewer',PASSWORD_DEFAULT)]);
$reviewerUserId=(int)db()->lastInsertId();
query('INSERT INTO employees(user_id,employee_number,first_name,last_name,department_id) VALUES(?,?,?,?,?)',
    [$reviewerUserId,'SYN5411-R1','Synthetic','Reviewer',$departmentId]);
$reviewerId=(int)db()->lastInsertId();
query('INSERT INTO users(email,username,role,is_active) VALUES(?,?,\'student\',1)',
    ['phase5411.student2@example.invalid','phase5411.student2']);
$student2UserId=(int)db()->lastInsertId();
query('INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES(?,?,?,?,?,?)',
    [$student2UserId,'SYN5411-002','Synthetic','Student Two',$programId,3]);
$student2Id=(int)db()->lastInsertId();

query('INSERT INTO curriculums(program_id,curriculum_name,curriculum_version,effective_academic_year,is_active) VALUES(?,?,?,?,1)',
    [$programId,'Synthetic BSIT Curriculum','A','2025-2026']);
$curriculumId=(int)db()->lastInsertId();
query('INSERT INTO curriculum_applicable_cohorts(curriculum_id,program_id,admission_academic_year,review_status,source_reference,verified_by,verified_at) VALUES(?,?,?,\'VERIFIED\',?,?,UTC_TIMESTAMP())',
    [$curriculumId,$programId,'2025-2026','SYNTHETIC TEST FIXTURE',$reviewerId]);
query("INSERT INTO student_academic_profiles(student_id,target_petition_year_level,target_petition_semester) VALUES(?,2,'1st Semester')",[$studentId]);
query("INSERT INTO student_academic_profiles(student_id,target_petition_year_level,target_petition_semester) VALUES(?,2,'1st Semester')",[$student2Id]);

$subjects=[];
$definitions=[
    'p1'=>['TEST-P1','IT 143','Synthetic prerequisite 1',1,'1st Semester'],
    'p2'=>['TEST-P2','IT 102','Synthetic prerequisite 2',1,'1st Semester'],
    'p3'=>['TEST-P3','IT 103','Synthetic prerequisite 3',1,'2nd Semester'],
    'p4'=>['TEST-P4','IT 104','Synthetic CACR prerequisite',2,'1st Semester'],
    'p5'=>['TEST-P5','IT 105','Synthetic resubmission prerequisite',2,'2nd Semester'],
    'p6'=>['TEST-P6','IT 106','Synthetic pending prerequisite',2,'2nd Semester'],
    'p7'=>['TEST-P7','IT 107','Synthetic rollback prerequisite',2,'2nd Semester'],
    'pf'=>['TEST-PF','IT 209','Synthetic failed-outcome prerequisite',1,'1st Semester'],
    'no_prereq'=>['TEST-T0','IT 200','Synthetic no-prerequisite target',2,'1st Semester'],
    'single'=>['TEST-T1','IT 201','Synthetic single-prerequisite target',2,'1st Semester'],
    'multiple'=>['TEST-T2','IT 202','Synthetic multiple-prerequisite target',2,'1st Semester'],
    'failed'=>['TEST-T3','IT 203','Synthetic failed target',2,'1st Semester'],
    'inc'=>['TEST-T4','IT 204','Synthetic INC target',2,'1st Semester'],
    'missing'=>['TEST-T5','IT 205','Synthetic missing target',2,'1st Semester'],
    'rejected'=>['TEST-T6','IT 206','Synthetic rejected/resubmission target',2,'1st Semester'],
    'pending'=>['TEST-T7','IT 207','Synthetic pending target',2,'1st Semester'],
    'unverified'=>['TEST-T8','IT 208','Synthetic unverified target',2,'1st Semester'],
    'cacr_target'=>['TEST-T9','IT 409','Synthetic CACR target',4,'1st Semester'],
];
foreach($definitions as $key=>[$globalCode,$officialCode,$title,$year,$period]) {
    query('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES(?,?,3,?,1)',[$globalCode,$title,$departmentId]);
    $subjectId=(int)db()->lastInsertId();
    query('INSERT INTO subject_programs(subject_id,program_id) VALUES(?,?)',[$subjectId,$programId]);
    $status=match($key) {
        'no_prereq' => 'VERIFIED_NO_PREREQUISITES',
        'unverified' => 'UNVERIFIED',
        'single','multiple','failed','inc','missing','rejected','pending' => 'VERIFIED_WITH_PREREQUISITES',
        default => 'VERIFIED_NO_PREREQUISITES',
    };
    query('INSERT INTO curriculum_subjects(curriculum_id,subject_id,curriculum_year_level,curriculum_semester,subject_classification,prerequisite_verification_status,document_review_status) VALUES(?,?,?,?,?,?,\'VERIFIED\')',
        [$curriculumId,$subjectId,$year,$period,'required',$status]);
    $csId=(int)db()->lastInsertId();
    query('INSERT INTO curriculum_subject_definitions(curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,source_reference) VALUES(?,?,?,?,3,?)',
        [$curriculumId,$csId,$officialCode,$title,'Synthetic fixture only']);
    $subjects[$key]=['subject_id'=>$subjectId,'cs_id'=>$csId,'code'=>$officialCode];
}
$edge = static function(string $target,string $prerequisite) use($curriculumId,$subjects):void {
    query('INSERT INTO subject_prerequisites(curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES(?,?,?)',
        [$curriculumId,$subjects[$target]['cs_id'],$subjects[$prerequisite]['cs_id']]);
};
$edge('single','p2'); $edge('multiple','p2'); $edge('multiple','p3'); $edge('failed','pf');
$edge('inc','p3'); $edge('missing','p4'); $edge('rejected','p5'); $edge('pending','p6'); $edge('unverified','p1');
query("INSERT INTO curriculum_subject_requirements(curriculum_id,curriculum_subject_id,requirement_kind,requirement_text,review_status,source_reference,reviewed_by,reviewed_at)
    VALUES(?,?,'special','CACR','VERIFIED','Synthetic test fixture',?,UTC_TIMESTAMP())",[$curriculumId,$subjects['cacr_target']['cs_id'],$reviewerId]);

// A second version maps a different internal subject to the same official code.
query('INSERT INTO curriculums(program_id,curriculum_name,curriculum_version,effective_academic_year,is_active) VALUES(?,?,?,?,1)',
    [$programId,'Synthetic BSIT Curriculum','B','2026-2027']);
$curriculum2Id=(int)db()->lastInsertId();
query('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES(?,?,3,?,1)',
    ['TEST-P1-V2','Version 2 prerequisite',$departmentId]);
$subject2Id=(int)db()->lastInsertId();
query('INSERT INTO curriculum_subjects(curriculum_id,subject_id,curriculum_year_level,curriculum_semester,subject_classification,prerequisite_verification_status,document_review_status) VALUES(?,?,1,\'1st Semester\',\'required\',\'VERIFIED_NO_PREREQUISITES\',\'VERIFIED\')',[$curriculum2Id,$subject2Id]);
$version2CsId=(int)db()->lastInsertId();
query('INSERT INTO curriculum_subject_definitions(curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,source_reference) VALUES(?,?,?,?,3,?)',
    [$curriculum2Id,$version2CsId,'IT 143','Synthetic prerequisite version 2','Synthetic fixture only']);
$subjects['p1v2']=['subject_id'=>$subject2Id,'cs_id'=>$version2CsId,'code'=>'IT 143'];

// Install one synthetic active offering for the direct petition-eligibility test.
query('INSERT INTO semesters(academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES(\'2098-2099\',\'1st Semester\',1,UTC_TIMESTAMP()-INTERVAL 1 DAY,UTC_TIMESTAMP()+INTERVAL 1 DAY)');
$semesterId=(int)db()->lastInsertId();
query('INSERT INTO subject_offerings(subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES(?,?,1,0,1)',[$subjects['no_prereq']['subject_id'],$semesterId]);
query('INSERT INTO student_term_enrollments(student_id,semester_id,verified_at,status) VALUES(?,?,UTC_TIMESTAMP(),\'enrolled\')',[$studentId,$semesterId]);

$_SESSION=['user_id'=>$reviewerUserId,'auth_version'=>1,'last_seen'=>time()];
$noPrereq=student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['no_prereq']['cs_id']);
phase5411_assert($noPrereq['eligible'],'verified subject with no prerequisites is eligible');
$candidateRows=student_curriculum_petition_subjects($studentId);
phase5411_assert((bool)array_filter($candidateRows,static fn($r)=>(int)$r['curriculum_subject_id']===$subjects['no_prereq']['cs_id']),'verified no-prerequisite subject passes petition eligibility filters');

$missing=student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['single']['cs_id']);
phase5411_assert(!$missing['eligible']&&$missing['missing'][0]['subject_code']==='IT 102','missing prerequisite blocks and names exact curriculum subject');
$pending=phase5411_pending_proof($studentId,$subjects['p2']['cs_id'],'pass');
phase5411_assert(student_curriculum_completion_state($studentId,$subjects['p2']['cs_id'])['state']==='pending','pending evidence does not count as a completion');
phase5411_assert(in_array($subjects['p4']['cs_id'],array_column(academic_evidence_subject_options($studentId),'curriculum_subject_id')),'CACR-required missing course is offered by the evidence selector');
phase5411_review_as($reviewerUserId,1,$pending['proof_id'],'verified','passed');
$linked=query("SELECT p.verification_status,r.completion_status,r.verification_status AS record_status,r.verified_by,r.verified_at
    FROM academic_proofs p JOIN academic_proof_records pr ON pr.proof_id=p.proof_id
    JOIN student_subject_records r ON r.record_id=pr.record_id WHERE p.proof_id=?",[$pending['proof_id']])->fetch();
phase5411_assert($linked['verification_status']==='verified'&&$linked['completion_status']==='passed'&&$linked['record_status']==='verified'&&(int)$linked['verified_by']===$reviewerId&&!empty($linked['verified_at']),'review atomically writes proof, linked pass, reviewer, and timestamp');
phase5411_assert((int)query('SELECT COUNT(*) FROM academic_proof_verifications WHERE proof_id=? AND result=\'verified\' AND verified_by=?',[$pending['proof_id'],$reviewerId])->fetchColumn()===1,'verification history records reviewer decision');
phase5411_assert(student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['single']['cs_id'])['eligible'],'verified passing prerequisite enables target without a curriculum assignment');
phase5411_expect_denied(static fn()=>phase5411_review_as($reviewerUserId,1,$pending['proof_id'],'verified','passed'),'duplicate verification is rejected');
phase5411_assert((int)query('SELECT COUNT(*) FROM academic_proof_verifications WHERE proof_id=?',[$pending['proof_id']])->fetchColumn()===1,'duplicate review creates no second verification row');

query("INSERT INTO student_subject_records(student_id,curriculum_subject_id,completion_status,verification_status,verification_source) VALUES(?,?,'failed','verified','manual')",[$studentId,$subjects['p3']['cs_id']]);
$p2Failed=phase5411_pending_proof($studentId,$subjects['pf']['cs_id'],'failed');
phase5411_review_as($reviewerUserId,1,$p2Failed['proof_id'],'verified','failed');
phase5411_assert(student_curriculum_completion_state($studentId,$subjects['pf']['cs_id'])['state']==='failed','failed outcome stays failed');
phase5411_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['failed']['cs_id'])['eligible'],'failed prerequisite blocks target');
phase5411_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['multiple']['cs_id'])['eligible']&&count(student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['multiple']['cs_id'])['missing'])===1,'multiple prerequisites block when one is failed');

query('DELETE FROM student_subject_records WHERE student_id=? AND curriculum_subject_id=?',[$studentId,$subjects['p3']['cs_id']]);
$p3Inc=phase5411_pending_proof($studentId,$subjects['p3']['cs_id'],'inc');
phase5411_review_as($reviewerUserId,1,$p3Inc['proof_id'],'verified','incomplete');
phase5411_assert(student_curriculum_completion_state($studentId,$subjects['p3']['cs_id'])['state']==='incomplete'&&!student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['inc']['cs_id'])['eligible'],'INC blocks prerequisite target');
phase5411_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['missing']['cs_id'])['eligible'],'missing record blocks prerequisite target');
phase5411_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['unverified']['cs_id'])['eligible'],'unverified prerequisite definition fails closed');

$p5Rejected=phase5411_pending_proof($studentId,$subjects['p5']['cs_id'],'reject');
phase5411_review_as($reviewerUserId,1,$p5Rejected['proof_id'],'rejected');
phase5411_assert(student_curriculum_completion_state($studentId,$subjects['p5']['cs_id'])['state']==='pending'&&!student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['rejected']['cs_id'])['eligible'],'rejected evidence does not satisfy prerequisite');
$p5Resubmitted=phase5411_pending_proof($studentId,$subjects['p5']['cs_id'],'resubmit');
phase5411_review_as($reviewerUserId,1,$p5Resubmitted['proof_id'],'verified','passed');
phase5411_assert(student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['rejected']['cs_id'])['eligible'],'a new proof can be reviewed after prior proof rejection');

$p6Pending=phase5411_pending_proof($studentId,$subjects['p6']['cs_id'],'pending');
phase5411_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['pending']['cs_id'])['eligible'],'pending evidence blocks target');
$options=academic_evidence_subject_options($studentId);
phase5411_assert(!in_array($subjects['p1']['cs_id'],array_column($options,'curriculum_subject_id'))&&!in_array($subjects['p1v2']['cs_id'],array_column($options,'curriculum_subject_id')),'evidence selector excludes both ambiguous identities for a reused subject code');
phase5411_assert(student_curriculum_completion_state($studentId,$subjects['p1v2']['cs_id'])['state']==='missing','same subject code in another curriculum has independent completion identity');

$_SESSION=['user_id'=>$studentUserId,'auth_version'=>1,'last_seen'=>time()];
phase5411_expect_denied(static fn()=>academic_evidence_review($p6Pending['proof_id'],'verified','Unauthorized synthetic review.','passed'),'student cannot verify academic evidence');
phase5411_assert(query('SELECT verification_status FROM academic_proofs WHERE proof_id=?',[$p6Pending['proof_id']])->fetchColumn()==='pending','unauthorized review leaves proof pending');
$_SESSION=['user_id'=>$reviewerUserId,'auth_version'=>1,'last_seen'=>time()];

// Two independent PHP processes submit the same decision at nearly the same time.
$concurrentProof=$p6Pending['proof_id'];
db()->exec("CREATE TRIGGER phase5411_delay_review BEFORE UPDATE ON academic_proofs FOR EACH ROW BEGIN IF OLD.proof_id={$concurrentProof} AND OLD.verification_status='pending' THEN DO SLEEP(1); END IF; END");
$workerCode='require '.var_export(dirname(__DIR__).'/app/bootstrap.php',true).'; require '.var_export(dirname(__DIR__).'/app/academic_evidence.php',true).'; $_SESSION=["user_id"=>'.$reviewerUserId.',"auth_version"=>1,"last_seen"=>time()]; try { academic_evidence_review('.$concurrentProof.',"verified","Concurrent synthetic review.","passed"); echo "committed"; } catch (DomainException) { echo "rejected"; }';
$workers=[];
for($i=0;$i<2;$i++) {
    $pipes=[];
    $process=proc_open([PHP_BINARY,'-r',$workerCode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process)) throw new RuntimeException('Could not start concurrent isolated reviewer process.');
    fclose($pipes[0]);
    $workers[]=['process'=>$process,'stdout'=>$pipes[1],'stderr'=>$pipes[2]];
}
$workerResults=[];
foreach($workers as $worker) {
    $workerResults[]=trim(stream_get_contents($worker['stdout']));
    $workerError=trim(stream_get_contents($worker['stderr']));
    fclose($worker['stdout']); fclose($worker['stderr']);
    if(proc_close($worker['process'])!==0) throw new RuntimeException('Concurrent isolated reviewer process failed: '.$workerError);
}
db()->exec('DROP TRIGGER phase5411_delay_review');
sort($workerResults);
phase5411_assert($workerResults===['committed','rejected'],'concurrent duplicate review permits exactly one decision');
phase5411_assert((int)query('SELECT COUNT(*) FROM academic_proof_verifications WHERE proof_id=?',[$concurrentProof])->fetchColumn()===1
    &&query('SELECT verification_status FROM student_subject_records WHERE record_id=?',[$p6Pending['record_id']])->fetchColumn()==='verified','concurrent review leaves one verified linked record and one history row');

// Forged cross-student record linkage is rejected without changing either row.
$cross=query("INSERT INTO academic_proofs(student_id,storage_key,original_filename,mime_type,file_size,sha256,verification_status,evidence_purpose) VALUES(?,?,?,'application/pdf',12,?,'pending','subject_record')",
    [$studentId,'phase5411-cross.pdf','synthetic-cross.pdf',hash('sha256','cross')]);
$crossProofId=(int)db()->lastInsertId();
query("INSERT INTO student_subject_records(student_id,curriculum_subject_id,completion_status,verification_status,verification_source) VALUES(?,?,'not_started','pending','manual')",
    [$student2Id,$subjects['p2']['cs_id']]);
$crossRecordId=(int)db()->lastInsertId();
query('INSERT INTO academic_proof_records(proof_id,record_id) VALUES(?,?)',[$crossProofId,$crossRecordId]);
phase5411_expect_denied(static fn()=>academic_evidence_review($crossProofId,'verified','Cross-student attempt.','passed'),'cross-student proof-record link is rejected');
phase5411_assert(query('SELECT verification_status FROM academic_proofs WHERE proof_id=?',[$crossProofId])->fetchColumn()==='pending'&&query('SELECT verification_status FROM student_subject_records WHERE record_id=?',[$crossRecordId])->fetchColumn()==='pending','cross-student denial leaves both rows unchanged');

$cacr=student_curriculum_subject_eligibility($studentId,$curriculumId,$subjects['cacr_target']['cs_id']);
phase5411_assert(!$cacr['eligible']&&in_array('IT 104',array_column($cacr['missing'],'subject_code')),'CACR validator names missing required lower-year course');
phase5411_assert(in_array($subjects['p4']['cs_id'],array_column(academic_evidence_subject_options($studentId),'curriculum_subject_id')),'CACR missing course remains selectable for evidence');

// Inject failure after the proof, record, and verification history writes; all must roll back.
$rollback=phase5411_pending_proof($studentId,$subjects['p7']['cs_id'],'rollback');
db()->exec("CREATE TRIGGER phase5411_inject_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='academic_evidence_verified' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Phase 5.4.1.1 injected rollback test'; END IF; END");
$rolledBack=false;
try { phase5411_review_as($reviewerUserId,1,$rollback['proof_id'],'verified','passed'); } catch (Throwable) { $rolledBack=true; }
db()->exec('DROP TRIGGER phase5411_inject_audit_failure');
phase5411_assert($rolledBack&&query('SELECT verification_status FROM academic_proofs WHERE proof_id=?',[$rollback['proof_id']])->fetchColumn()==='pending'
    &&query('SELECT verification_status FROM student_subject_records WHERE record_id=?',[$rollback['record_id']])->fetchColumn()==='pending'
    &&(int)query('SELECT COUNT(*) FROM academic_proof_verifications WHERE proof_id=?',[$rollback['proof_id']])->fetchColumn()===0,'injected audit failure rolls back proof, record, and verification history');

echo "SYNTHETIC STUDENT: phase5411.student (isolated database only)\n";
echo "SYNTHETIC REVIEWER: phase5411.reviewer (isolated database only)\n";
echo "SYNTHETIC CURRICULUM: {$curriculumId}; no production IDs used\n";
