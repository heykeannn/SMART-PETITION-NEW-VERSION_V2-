<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/academic_evidence.php';
if (env('PHASE52_ISOLATED_TEST','0') !== '1' || (int)env('DB_PORT','3306') === 3306) throw new RuntimeException('Refusing to run without the isolated Phase 5.2 database port.');
$pdo=db();
$student=query('SELECT s.*,u.user_id,u.auth_version FROM students s JOIN users u ON u.user_id=s.user_id WHERE s.is_deleted=0 ORDER BY s.student_id LIMIT 1')->fetch();
$actor=query("SELECT u.user_id,u.auth_version,e.employee_id FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.role='department_head' AND u.is_active=1 ORDER BY u.user_id LIMIT 1")->fetch();
if(!$student||!$actor) throw new RuntimeException('Isolated database needs a student and department head fixture.');
$studentId=(int)$student['student_id'];
$curriculum=query('SELECT curriculum_id,program_id FROM curriculums WHERE program_id=? ORDER BY curriculum_id LIMIT 1',[(int)$student['program_id']])->fetch();
if(!$curriculum) throw new RuntimeException('Isolated database has no curriculum for the selected student program.');
$protected=[];
foreach(['students','petitions','curriculums','subjects'] as $table) $protected[$table]=(int)query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
$pdo->beginTransaction();
try {
    $_SESSION=['user_id'=>(int)$actor['user_id'],'auth_version'=>(int)$actor['auth_version'],'last_seen'=>time()];
    putenv('ACADEMIC_FOUNDATION_VERIFIER_ROLES=department_head');
    $makeProof=static function(string $purpose,string $key) use($studentId):int {
        query("INSERT INTO academic_proofs(student_id,storage_key,original_filename,mime_type,file_size,sha256,verification_status,evidence_purpose) VALUES(?,?,?, 'application/pdf',10,?,'pending',?)",
            [$studentId,$key,$key.'.pdf',str_repeat('c',64),$purpose]);
        return (int)db()->lastInsertId();
    };
    $cohortProof=$makeProof('admission_cohort','phase52-admission-'.bin2hex(random_bytes(5)));
    $standingProof=$makeProof('fourth_year_standing','phase52-standing-'.bin2hex(random_bytes(5)));
    $rejectedProof=$makeProof('admission_cohort','phase52-rejected-'.bin2hex(random_bytes(5)));
    $denied=false;
    try { student_curriculum_assignment_verify($studentId,(int)$curriculum['curriculum_id'],'2025-2026','test evidence'); } catch(DomainException) { $denied=true; }
    if(!$denied) throw new RuntimeException('Pending evidence unexpectedly allowed assignment verification.');
    academic_evidence_review($cohortProof,'verified','Isolated reviewed admission evidence.');
    academic_evidence_review($standingProof,'verified','Isolated reviewed standing evidence.');
    academic_evidence_review($rejectedProof,'rejected','Isolated rejected admission evidence.');
    curriculum_cohort_verify((int)$curriculum['curriculum_id'],'2025-2026','Isolated university source.');
    student_curriculum_assignment_verify($studentId,(int)$curriculum['curriculum_id'],'2025-2026','Isolated admission evidence.');
    student_fourth_year_standing_verify($studentId,true,$standingProof,'Approved criteria test fixture.');
    $profile=query('SELECT curriculum_id,admission_academic_year,curriculum_assignment_status,admission_evidence_proof_id,standing_verification_status,fourth_year_standing_met,standing_evidence_proof_id FROM student_academic_profiles WHERE student_id=?',[$studentId])->fetch();
    if((int)$profile['curriculum_id']!==(int)$curriculum['curriculum_id']||$profile['admission_academic_year']!=='2025-2026'||$profile['curriculum_assignment_status']!=='VERIFIED'||(int)$profile['admission_evidence_proof_id']!==$cohortProof||$profile['standing_verification_status']!=='VERIFIED'||(int)$profile['fourth_year_standing_met']!==1||(int)$profile['standing_evidence_proof_id']!==$standingProof) throw new RuntimeException('Verified evidence did not persist to academic profile.');
    if(query('SELECT verification_status FROM academic_proofs WHERE proof_id=?',[$rejectedProof])->fetchColumn()!=='rejected') throw new RuntimeException('Rejected evidence status did not persist.');
    if((int)query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('academic_evidence_verified','academic_evidence_rejected','curriculum_admission_cohort_verified','student_curriculum_assignment_verified','student_fourth_year_standing_verified')")->fetchColumn()<5) throw new RuntimeException('Expected review audit events were not recorded.');
    $_SESSION=['user_id'=>(int)$student['user_id'],'auth_version'=>(int)$student['auth_version'],'last_seen'=>time()];
    $unauthorized=false;
    try { academic_evidence_review($makeProof('other','phase52-denied-'.bin2hex(random_bytes(5))),'verified','forged review'); } catch(DomainException) { $unauthorized=true; }
    if(!$unauthorized) throw new RuntimeException('Student account unexpectedly reviewed academic evidence.');
    $pdo->rollBack();
} catch(Throwable $error) {
    if($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}
foreach($protected as $table=>$count) if((int)query("SELECT COUNT(*) FROM `$table`")->fetchColumn()!==$count) throw new RuntimeException("Rollback did not preserve {$table} rows.");
echo "PASS: pending evidence blocks assignment; verified evidence supports reviewed cohort/assignment and standing decisions\n";
echo "PASS: rejected evidence remains rejected and audit records are created transactionally\n";
echo "PASS: student account cannot review academic evidence\n";
echo "PASS: isolated student, petition, curriculum, and subject records preserved after rollback\n";
