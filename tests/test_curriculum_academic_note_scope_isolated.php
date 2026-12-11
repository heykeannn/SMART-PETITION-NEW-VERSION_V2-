<?php
declare(strict_types=1);

$testDb = getenv('CURRICULUM_NOTE_SCOPE_TEST_DB') ?: '';
if (!preg_match('/^[a-zA-Z0-9_]+$/D',$testDb)
    || getenv('CURRICULUM_NOTE_SCOPE_TEST') !== '1'
    || $testDb === 'evsu_petition_system') {
    throw new RuntimeException('Set CURRICULUM_NOTE_SCOPE_TEST=1 and CURRICULUM_NOTE_SCOPE_TEST_DB to an isolated schema-28 database.');
}
putenv('DB_DATABASE='.$testDb);
putenv('ACADEMIC_FOUNDATION_VERIFIER_ROLES=department_head');
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';

$pdo = db();
if ((string)$pdo->query('SELECT DATABASE()')->fetchColumn() !== $testDb
    || (int)query('SELECT COUNT(*) FROM schema_versions WHERE version=28')->fetchColumn() !== 1) {
    throw new RuntimeException('Refusing test writes: isolated schema identity or migration 028 marker mismatch.');
}
$reviewer = query("SELECT u.user_id,u.auth_version,e.employee_id FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.role='department_head' AND u.is_active=1 ORDER BY u.user_id LIMIT 1")->fetch();
$programId = (int)query('SELECT program_id FROM programs ORDER BY program_id LIMIT 1')->fetchColumn();
$subjects = query('SELECT subject_id FROM subjects ORDER BY subject_id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
if (!$reviewer || !$programId || count($subjects)<2) throw new RuntimeException('The isolated schema needs one verifier, program, and two catalog subjects.');
$_SESSION = ['user_id'=>(int)$reviewer['user_id'],'auth_version'=>(int)$reviewer['auth_version'],'last_seen'=>time()];

function note_scope_integration_assert(bool $condition,string $label): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}

$pdo->beginTransaction();
try {
    query('INSERT INTO curriculums(program_id,curriculum_name,curriculum_version,effective_academic_year,is_active) VALUES(?,?,?,?,0)',
        [$programId,'Note scope integration '.bin2hex(random_bytes(4)),'synthetic test','2026-2027']);
    $curriculumId=(int)$pdo->lastInsertId();
    $subjectIds=[];
    foreach($subjects as $subjectId) {
        query("INSERT INTO curriculum_subjects(curriculum_id,subject_id,curriculum_year_level,curriculum_semester,subject_classification,prerequisite_verification_status,document_review_status) VALUES(?,?,1,'1st Semester','required','VERIFIED_NO_PREREQUISITES','VERIFIED')",[$curriculumId,(int)$subjectId]);
        $subjectIds[]=(int)$pdo->lastInsertId();
    }
    query("INSERT INTO curriculum_academic_notes(curriculum_id,note_text,source_reference,review_status) VALUES(?,?,'Synthetic official reference','REVIEW_REQUIRED')",[$curriculumId,'Synthetic scope test note']);
    $noteId=(int)$pdo->lastInsertId();
    note_scope_integration_assert(count(curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[0]))===1
        && count(curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[1]))===1,'new notes fail closed for every subject until scope review');

    curriculum_academic_note_scope_review($curriculumId,$noteId,'SUBJECTS',[$subjectIds[0]],'Synthetic applicability review',false);
    note_scope_integration_assert(count(curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[0]))===1
        && curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[1])===[],'subject-scoped note blocks only its exact mapped subject');

    query("INSERT INTO curriculum_subject_requirements(curriculum_id,curriculum_subject_id,requirement_kind,requirement_text,review_status,source_reference,reviewed_by,reviewed_at) VALUES(?,?,'special','Synthetic verified subject requirement','VERIFIED','Synthetic official reference',?,UTC_TIMESTAMP())",[$curriculumId,$subjectIds[0],(int)$reviewer['employee_id']]);
    curriculum_academic_note_scope_review($curriculumId,$noteId,'RESOLVED',[$subjectIds[0]],'Synthetic official reference',true);
    note_scope_integration_assert(curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[0])===[]
        && curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[1])===[],'resolved note requires verified subject rule and no longer blocks unrelated subjects');

    curriculum_academic_note_scope_review($curriculumId,$noteId,'GLOBAL',[],'Synthetic global policy reference',false);
    note_scope_integration_assert(count(curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[0]))===1
        && count(curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[1]))===1,'global requirement remains blocking across the curriculum');

    curriculum_academic_note_scope_review($curriculumId,$noteId,'INFORMATIONAL',[],'Synthetic informational source review',false);
    note_scope_integration_assert(curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[0])===[]
        && curriculum_academic_note_subject_blockers($curriculumId,$subjectIds[1])===[],'reviewed informational note does not block eligibility');
    $pdo->rollBack();
} catch(Throwable $error) {
    if($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}

echo "PASS: isolated curriculum note scope integration; all synthetic changes rolled back.\n";
