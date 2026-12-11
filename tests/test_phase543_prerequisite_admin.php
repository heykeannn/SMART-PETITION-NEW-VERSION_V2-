<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';

if (env('DB_DATABASE') !== env('PHASE543_TEST_DB', 'evsu_test_phase5411_20261130')) {
    throw new RuntimeException('Refusing prerequisite-admin writes outside the disposable Phase 5.4.1.1 database.');
}
$pdo = db();
if ((string)$pdo->query('SELECT DATABASE()')->fetchColumn() !== env('PHASE543_TEST_DB', 'evsu_test_phase5411_20261130')
    || (int)query('SELECT COUNT(*) FROM schema_versions WHERE version=24')->fetchColumn() !== 1) {
    throw new RuntimeException('Refusing prerequisite-admin writes: isolated database identity or schema version mismatch.');
}

function phase543_assert(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    echo "PASS: {$label}\n";
}

$admin = query("SELECT u.user_id,u.auth_version,e.employee_id FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.role='superadmin' AND u.is_active=1 ORDER BY u.user_id LIMIT 1")->fetch();
$curriculum = query('SELECT c.curriculum_id FROM curriculums c JOIN curriculum_subjects cs ON cs.curriculum_id=c.curriculum_id GROUP BY c.curriculum_id HAVING COUNT(*) >= 3 ORDER BY c.curriculum_id LIMIT 1')->fetchColumn();
if (!$admin || !$curriculum) throw new RuntimeException('Synthetic Super Admin profile or curriculum fixtures are missing.');
$_SESSION = ['user_id'=>(int)$admin['user_id'],'auth_version'=>(int)$admin['auth_version'],'last_seen'=>time()];
$curriculumId = (int)$curriculum;
$programId=(int)query('SELECT program_id FROM curriculums WHERE curriculum_id=?',[$curriculumId])->fetchColumn();
$originalNotes=query('SELECT note_id,review_status FROM curriculum_academic_notes WHERE curriculum_id=?',[$curriculumId])->fetchAll();
query("UPDATE curriculum_academic_notes SET review_status='VERIFIED' WHERE curriculum_id=?",[$curriculumId]);
$subjects=query('SELECT curriculum_subject_id,prerequisite_verification_status FROM curriculum_subjects WHERE curriculum_id=? ORDER BY curriculum_subject_id',[$curriculumId])->fetchAll();
$targetId=0;
foreach($subjects as $candidate) if($candidate['prerequisite_verification_status']==='VERIFIED_NO_PREREQUISITES'
    && curriculum_subject_identity_is_unambiguous_for_program($programId,(int)$candidate['curriculum_subject_id'])) {$targetId=(int)$candidate['curriculum_subject_id'];break;}
$otherIds=array_values(array_filter(array_map(static fn(array $row):int=>(int)$row['curriculum_subject_id'],$subjects),static fn(int $id):bool=>$id!==$targetId));
if(!$targetId||count($otherIds)<2) throw new RuntimeException('The disposable database needs an unambiguous no-prerequisite target and two other subject identities.');
[$prereqId,$otherId]=array_slice($otherIds,0,2);
$testStudentId = (int)query("SELECT student_id FROM student_academic_profiles WHERE curriculum_id=? AND curriculum_assignment_status='VERIFIED' ORDER BY student_id LIMIT 1", [$curriculumId])->fetchColumn();
if (!$testStudentId) throw new RuntimeException('A synthetic verified student assignment is required for the eligibility consistency test.');
$initialEligibility = student_curriculum_subject_eligibility($testStudentId, $curriculumId, $targetId);
if (!$initialEligibility['eligible']) throw new RuntimeException('The selected synthetic target must start eligible before prerequisite review is changed.');
phase543_assert(true, 'synthetic target starts eligible under its existing verified no-prerequisite definition');

$originalEdges = query('SELECT prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? ORDER BY prerequisite_curriculum_subject_id', [$curriculumId,$targetId])->fetchAll(PDO::FETCH_COLUMN);
$originalOtherEdges = query('SELECT prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? ORDER BY prerequisite_curriculum_subject_id', [$curriculumId,$prereqId])->fetchAll(PDO::FETCH_COLUMN);
$originalStates = query('SELECT curriculum_subject_id,prerequisite_verification_status,prerequisite_verified_by,prerequisite_verified_at,prerequisite_source_reference FROM curriculum_subjects WHERE curriculum_subject_id IN (?,?)', [$targetId,$prereqId])->fetchAll();
$otherCurriculumSubject = query('SELECT curriculum_subject_id FROM curriculum_subjects WHERE curriculum_id<>? ORDER BY curriculum_subject_id LIMIT 1', [$curriculumId])->fetchColumn();
if (!$otherCurriculumSubject) throw new RuntimeException('Second curriculum fixture is required for cross-curriculum rejection.');

try {
    set_prerequisites($curriculumId, $targetId, [$prereqId]);
    phase543_assert((int)query('SELECT COUNT(*) FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? AND prerequisite_curriculum_subject_id=?', [$curriculumId,$targetId,$prereqId])->fetchColumn() === 1, 'adding a same-curriculum prerequisite creates one relationship');
    phase543_assert(query('SELECT prerequisite_verification_status FROM curriculum_subjects WHERE curriculum_subject_id=?', [$targetId])->fetchColumn() === 'UNVERIFIED', 'changing prerequisite relationships resets review to UNVERIFIED');
    phase543_assert(!student_curriculum_subject_eligibility($testStudentId,$curriculumId,$targetId)['eligible'], 'student eligibility blocks while the edited prerequisite definition is unverified');

    set_prerequisites($curriculumId, $targetId, [$prereqId,$prereqId]);
    phase543_assert((int)query('SELECT COUNT(*) FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId,$targetId])->fetchColumn() === 1, 'duplicate submitted relationship IDs cannot create duplicate rows');

    foreach ([
        'self-reference'=>[$targetId,[$targetId]],
        'circular relationship'=>[$prereqId,[$targetId]],
        'cross-curriculum relationship'=>[$targetId,[(int)$otherCurriculumSubject]],
    ] as $label=>[$invalidTarget,$invalidPrerequisites]) {
        $rejected = false;
        try { set_prerequisites($curriculumId, (int)$invalidTarget, $invalidPrerequisites); }
        catch (DomainException) { $rejected = true; }
        phase543_assert($rejected, "{$label} is rejected by the existing service");
    }

    set_prerequisites($curriculumId, $targetId, []);
    phase543_assert((int)query('SELECT COUNT(*) FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId,$targetId])->fetchColumn() === 0, 'removing prerequisite relationships clears the selected list');
    phase543_assert(query('SELECT prerequisite_verification_status FROM curriculum_subjects WHERE curriculum_subject_id=?', [$targetId])->fetchColumn() === 'UNVERIFIED', 'removing relationships also leaves the definition unverified');

    $verificationAuditBefore = (int)query("SELECT COUNT(*) FROM audit_logs WHERE actor_user_id=? AND action='prerequisite_verification_updated' AND entity_id=?", [(int)$admin['user_id'],$targetId])->fetchColumn();
    set_prerequisite_verification($curriculumId, $targetId, 'VERIFIED_NO_PREREQUISITES', 'Synthetic Phase 5.4.3 test source');
    phase543_assert(query('SELECT prerequisite_verification_status FROM curriculum_subjects WHERE curriculum_subject_id=?', [$targetId])->fetchColumn() === 'VERIFIED_NO_PREREQUISITES', 'no-prerequisite status is saved only through explicit verification');
    phase543_assert(student_curriculum_subject_eligibility($testStudentId,$curriculumId,$targetId)['eligible'], 'student eligibility proceeds after an explicit verified no-prerequisite decision');
    phase543_assert((int)query("SELECT COUNT(*) FROM audit_logs WHERE actor_user_id=? AND action='prerequisite_verification_updated' AND entity_id=?", [(int)$admin['user_id'],$targetId])->fetchColumn() > $verificationAuditBefore, 'verification action writes an audit event');
} finally {
    query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id IN (?,?)', [$curriculumId,$targetId,$prereqId]);
    foreach ([[$targetId,$originalEdges],[$prereqId,$originalOtherEdges]] as [$restoreTarget,$edgeIds]) {
        foreach ($edgeIds as $restorePrerequisite) {
            query('INSERT INTO subject_prerequisites (curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES (?,?,?)', [$curriculumId,(int)$restoreTarget,(int)$restorePrerequisite]);
        }
    }
    foreach ($originalStates as $state) {
        query('UPDATE curriculum_subjects SET prerequisite_verification_status=?,prerequisite_verified_by=?,prerequisite_verified_at=?,prerequisite_source_reference=? WHERE curriculum_subject_id=?', [$state['prerequisite_verification_status'],$state['prerequisite_verified_by'],$state['prerequisite_verified_at'],$state['prerequisite_source_reference'],(int)$state['curriculum_subject_id']]);
    }
    foreach($originalNotes as $note) query('UPDATE curriculum_academic_notes SET review_status=? WHERE note_id=?',[$note['review_status'],(int)$note['note_id']]);
    echo "PASS: original isolated prerequisite edges and review states restored\n";
}
