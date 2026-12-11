<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/academic_evidence.php';

$expectedDb = env('PREREQUISITE_CONFIRMATION_TEST_DB', 'evsu_test_prereq_fix_20261202');
if (env('DB_DATABASE') !== $expectedDb || (string)db()->query('SELECT DATABASE()')->fetchColumn() !== $expectedDb) {
    throw new RuntimeException('Refusing prerequisite workflow test outside the disposable schema-only test database.');
}

function prereq_fix_assert(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    echo "PASS: {$label}\n";
}
function prereq_fix_reject(callable $work, string $label): void {
    $rejected = false;
    try { $work(); } catch (DomainException) { $rejected = true; }
    prereq_fix_assert($rejected, $label);
}

$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (['academic_proof_records','academic_proofs','student_subject_records','student_term_enrollments','program_subject_identity_prerequisite_edges','program_subject_identity_prerequisite_reviews','program_subject_prerequisite_edges','program_subject_prerequisite_reviews','program_subject_identity_offerings','program_subject_identities','subject_offerings','subject_programs','students','subjects','employees','audit_logs','users','programs','departments','semesters'] as $table) {
    $pdo->exec("DELETE FROM `{$table}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$pdo->exec('INSERT IGNORE INTO schema_versions(version) VALUES (24)');
$pdo->exec("INSERT INTO departments(department_code,department_name) VALUES ('TST','Prerequisite Workflow Test')");
$departmentId=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO programs(department_id,program_code,program_name) VALUES ({$departmentId},'TPRG','Synthetic Test Program')");
$programId=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO users(email,username,password_hash,role) VALUES ('test-admin@example.invalid','test-admin',?,'superadmin')")->execute([password_hash('synthetic-pass-only',PASSWORD_DEFAULT)]);
$adminUser=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO employees(user_id,employee_number,first_name,last_name) VALUES ({$adminUser},'TST-ADM','Synthetic','Reviewer')");
$adminEmployee=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO users(email,role) VALUES ('test-student@example.invalid','student')");
$studentUser=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES ({$studentUser},'TST-001','Synthetic','Student',{$programId},2)");
$studentId=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO semesters(academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES ('2099-2100','1st Semester',1,'2020-01-01 00:00:00','2099-12-31 23:59:59')");
$semesterId=(int)$pdo->lastInsertId();

$ids=[];
foreach ([['TST 101','Synthetic Target'],['TST 100','Synthetic Prerequisite'],['TST 102','Synthetic No Prerequisite']] as [$code,$title]) {
    $stmt=$pdo->prepare('INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES (?,?,3.0,?,1)');
    $stmt->execute([$code,$title,$departmentId]);$subjectId=(int)$pdo->lastInsertId();$ids[$code]=['subject_id'=>$subjectId];
    $pdo->prepare('INSERT INTO subject_programs(subject_id,program_id) VALUES (?,?)')->execute([$subjectId,$programId]);
    $pdo->prepare("INSERT INTO program_subject_identities(program_id,subject_id,subject_code,subject_title,academic_units,identity_review_status,source_reference,reviewed_by,reviewed_at) VALUES (?,?,?,?,3.0,'VERIFIED','Synthetic exact identity fixture',?,UTC_TIMESTAMP())")
        ->execute([$programId,$subjectId,$code,$title,$adminEmployee]);
    $ids[$code]['identity_id']=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO program_subject_identity_prerequisite_reviews(program_subject_identity_id,review_status,source_reference) VALUES (?,\'UNVERIFIED\',\'Synthetic pending fixture\')')->execute([$ids[$code]['identity_id']]);
    $pdo->prepare('INSERT INTO subject_offerings(subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (?,?,1,0,1)')->execute([$subjectId,$semesterId]);
    $pdo->prepare('INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (?,?,1,0,1)')->execute([$ids[$code]['identity_id'],$semesterId]);
}
$pdo->prepare('INSERT INTO student_term_enrollments(student_id,semester_id,verified_at,status) VALUES (?,?,UTC_TIMESTAMP(),\'enrolled\')')->execute([$studentId,$semesterId]);
$identityCountBefore=(int)$pdo->query('SELECT COUNT(*) FROM program_subject_identities')->fetchColumn();

$_SESSION=['user_id'=>$studentUser,'auth_version'=>1,'last_seen'=>time()];
prereq_fix_reject(fn()=>save_program_subject_prerequisite_management($programId,$ids['TST 101']['subject_id'],[$ids['TST 100']['subject_id']],'yes','Synthetic official source','verified',true),'unauthorized confirmation is rejected');
$_SESSION=['user_id'=>$adminUser,'auth_version'=>1,'last_seen'=>time()];
prereq_fix_reject(fn()=>save_program_subject_prerequisite_management($programId,$ids['TST 101']['subject_id'],[$ids['TST 100']['subject_id']],'yes','Synthetic official source','verified',false),'confirmation without explicit reviewer attestation is rejected');
save_program_subject_prerequisite_management($programId,$ids['TST 101']['subject_id'],[$ids['TST 100']['subject_id']],'yes','Synthetic academic source, section 4','proposed',false);
$proposal=program_subject_prerequisite_configuration($programId,$ids['TST 101']['subject_id']);
prereq_fix_assert($proposal['review_status']==='PROPOSED_WITH_PREREQUISITES' && count($proposal['prerequisites'])===1,'proposal and edge persist in program-level storage');
$studentConfig=program_subject_identity_prerequisite_configuration_for_student($ids['TST 101']['identity_id']);
prereq_fix_assert($studentConfig['review_status']==='PROPOSED_WITH_PREREQUISITES' && count($studentConfig['prerequisites'])===1,'student service can see proposal status without treating it as verified');

prereq_fix_reject(fn()=>save_program_subject_prerequisite_management($programId,$ids['TST 101']['subject_id'],[$ids['TST 100']['subject_id'],$ids['TST 100']['subject_id']],'yes','Synthetic review source','proposed',false),'duplicate prerequisite relationship is rejected');
prereq_fix_reject(fn()=>save_program_subject_prerequisite_management($programId,$ids['TST 100']['subject_id'],[$ids['TST 101']['subject_id']],'yes','Synthetic review source','proposed',false),'circular prerequisite relationship is rejected');

save_program_subject_prerequisite_management($programId,$ids['TST 101']['subject_id'],[$ids['TST 100']['subject_id']],'yes','Approved synthetic catalog, page 12','verified',true);
$verified=program_subject_prerequisite_configuration($programId,$ids['TST 101']['subject_id']);
prereq_fix_assert($verified['review_status']==='VERIFIED_WITH_PREREQUISITES' && $verified['source_reference']==='Approved synthetic catalog, page 12','authorized confirmation persists with the official source reference');
$reloadedConfig=program_subject_identity_prerequisite_configuration_for_student($ids['TST 101']['identity_id']);
prereq_fix_assert($reloadedConfig['review_status']==='VERIFIED_WITH_PREREQUISITES' && (int)$reloadedConfig['prerequisites'][0]['program_subject_identity_id']===$ids['TST 100']['identity_id'],'student eligibility reads the same verified exact relationship after reload');
prereq_fix_assert((int)$pdo->query('SELECT COUNT(*) FROM program_subject_identities')->fetchColumn()===$identityCountBefore,'confirmation reuses existing subject identities without creating duplicates');
prereq_fix_assert(academic_evidence_subject_is_requested($studentId,$ids['TST 100']['identity_id']),'verified prerequisite can be selected for academic evidence');
prereq_fix_reject(fn()=>save_program_subject_prerequisite_management($programId,$ids['TST 102']['subject_id'],[],'no','','verified',true),'verified decision without a source reference is rejected');
save_program_subject_prerequisite_management($programId,$ids['TST 102']['subject_id'],[],'no','Approved synthetic catalog, page 13','verified',true);
prereq_fix_assert(program_subject_prerequisite_configuration($programId,$ids['TST 102']['subject_id'])['review_status']==='VERIFIED_NO_PREREQUISITES','Confirm No Prerequisites persists explicitly');

$findTarget=static function() use($studentId,$ids): array {
    foreach(student_standalone_petition_subjects($studentId,true) as $row)if((int)$row['program_subject_identity_id']===$ids['TST 101']['identity_id'])return $row;
    throw new RuntimeException('Synthetic target did not reach the student prerequisite picker.');
};
$missing=$findTarget();
prereq_fix_assert(!$missing['eligible_to_submit'] && ($missing['direct_prerequisite_items'][0]['completion_state']??'')==='missing','missing academic record blocks and identifies the required prerequisite');
$pdo->prepare("INSERT INTO student_subject_records(student_id,program_subject_identity_id,completion_status,verification_status,verification_source) VALUES (?,?,'failed','verified','manual')")->execute([$studentId,$ids['TST 100']['identity_id']]);
$failed=$findTarget();
prereq_fix_assert(!$failed['eligible_to_submit'] && ($failed['direct_prerequisite_items'][0]['completion_state']??'')==='failed','verified failed prerequisite blocks eligibility');
$pdo->exec('DELETE FROM student_subject_records');
$pdo->prepare("INSERT INTO student_subject_records(student_id,program_subject_identity_id,completion_status,verification_status,verification_source) VALUES (?,?,'not_started','pending','manual')")->execute([$studentId,$ids['TST 100']['identity_id']]);
$recordId=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO academic_proofs(student_id,storage_key,original_filename,mime_type,file_size,sha256,verification_status,evidence_purpose) VALUES (?,'synthetic-pending','pending.png','image/png',1,REPEAT('a',64),'pending','subject_record')")->execute([$studentId]);
$proofId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO academic_proof_records(proof_id,record_id) VALUES (?,?)')->execute([$proofId,$recordId]);
$pending=$findTarget();$evidence=academic_evidence_subject_options($studentId);
prereq_fix_assert(!$pending['eligible_to_submit'] && ($pending['direct_prerequisite_items'][0]['completion_state']??'')==='pending','pending academic record blocks eligibility');
prereq_fix_assert(count($evidence)===1 && $evidence[0]['latest_evidence_status']==='pending','pending evidence remains visible for authorized review');
$pdo->prepare("UPDATE academic_proofs SET verification_status='rejected' WHERE proof_id=?")->execute([$proofId]);
$rejectedOptions=academic_evidence_subject_options($studentId);
prereq_fix_assert(count($rejectedOptions)===1 && $rejectedOptions[0]['latest_evidence_status']==='rejected','rejected evidence does not become a verified pass and remains eligible for resubmission');
$pdo->exec('DELETE FROM academic_proof_records');$pdo->exec('DELETE FROM academic_proofs');$pdo->exec('DELETE FROM student_subject_records');
$pdo->prepare("INSERT INTO student_subject_records(student_id,program_subject_identity_id,completion_status,verification_status,verification_source,verified_by,verified_at) VALUES (?,?,'passed','verified','manual',?,UTC_TIMESTAMP())")->execute([$studentId,$ids['TST 100']['identity_id'],$adminEmployee]);
$passed=$findTarget();
prereq_fix_assert($passed['eligible_to_submit'] && ($passed['direct_prerequisite_items'][0]['completion_state']??'')==='passed','verified passing prerequisite satisfies eligibility');
prereq_fix_assert(academic_evidence_subject_options($studentId)===[],'verified pass removes the prerequisite from the evidence request selector');

// A confirmed, exact and unique prerequisite can collect preliminary evidence
// while identity review is pending, but neither the student nor reviewer can
// treat it as a verified completion until the exact identity is resolved.
$pdo->prepare("UPDATE program_subject_identities SET identity_review_status='UNVERIFIED' WHERE program_subject_identity_id=?")
    ->execute([$ids['TST 100']['identity_id']]);
$pdo->prepare('DELETE FROM student_subject_records WHERE student_id=? AND program_subject_identity_id=?')
    ->execute([$studentId,$ids['TST 100']['identity_id']]);
$unresolvedButExact=$findTarget();
$unresolvedItem=$unresolvedButExact['direct_prerequisite_items'][0];
prereq_fix_assert(academic_evidence_subject_identity_is_uniquely_resolved($studentId,$ids['TST 100']['identity_id'])
    && petition_prerequisite_identity_is_resolved_for_evidence($unresolvedButExact,$unresolvedItem,$studentId),
    'confirmed exact unique prerequisite allows preliminary evidence collection while identity review is pending');
prereq_fix_assert(!petition_prerequisite_identity_is_reviewed($unresolvedButExact,$unresolvedItem,$studentId)
    && !$unresolvedButExact['eligible_to_submit'] && !academic_evidence_subject_is_requested($studentId,$ids['TST 100']['identity_id']),
    'unverified prerequisite identity remains ineligible and outside the verified evidence selector');
prereq_fix_assert(petition_application_prerequisite(['student_id'=>$studentId],$unresolvedButExact,$ids['TST 100']['identity_id'])['curriculum_subject_id']===$ids['TST 100']['identity_id'],
    'petition-specific upload authorization accepts only the unique prerequisite from its confirmed target');
$pdo->prepare("INSERT INTO program_subject_identities(program_id,subject_id,subject_code,subject_title,academic_units,identity_review_status,source_reference) VALUES (?,?, 'TST 100 ALT','Synthetic ambiguous prerequisite',3.0,'UNVERIFIED','Synthetic ambiguous fixture')")
    ->execute([$programId,$ids['TST 100']['subject_id']]);
prereq_fix_assert(!academic_evidence_subject_identity_is_uniquely_resolved($studentId,$ids['TST 100']['identity_id'])
    && !petition_prerequisite_identity_is_resolved_for_evidence($unresolvedButExact,$unresolvedItem,$studentId),
    'ambiguous subject identity blocks preliminary evidence collection');
echo "RESULT: isolated schema fixture completed with all assertions passing; no live database writes were made.\n";
