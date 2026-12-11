<?php
declare(strict_types=1);

// Run against an isolated schema-24 copy. All fixture mutations are rolled back.
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';
set_exception_handler(static function (Throwable $error): void { fwrite(STDERR, get_class($error) . ': ' . $error->getMessage() . PHP_EOL); exit(1); });

if (env('PHASE5_ISOLATED_TEST', '0') !== '1' || env('DB_DATABASE') !== env('PHASE5_ISOLATED_DB', 'evsu_test_phase5411_20261130')) {
    throw new RuntimeException('Refusing eligibility fixtures unless explicitly pointed at the approved disposable schema-24 database.');
}

function phase5_assert(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    echo "PASS: {$label}\n";
}

$pdo = db();
if ((string)$pdo->query('SELECT DATABASE()')->fetchColumn() !== env('PHASE5_ISOLATED_DB', 'evsu_test_phase5411_20261130')
    || (int)query('SELECT COUNT(*) FROM schema_versions WHERE version=24')->fetchColumn() !== 1) {
    throw new RuntimeException('Refusing to write: database identity or schema version does not match the approved isolated environment.');
}
$curriculumId = (int)query('SELECT curriculum_id FROM curriculums ORDER BY curriculum_id LIMIT 1')->fetchColumn();
if (!$curriculumId) throw new RuntimeException('Isolated database needs at least one curriculum.');
$special = query("SELECT r.requirement_text,cs.curriculum_subject_id FROM curriculum_subject_requirements r JOIN curriculum_subjects cs ON cs.curriculum_subject_id=r.curriculum_subject_id WHERE r.curriculum_id=? AND r.requirement_kind='special' ORDER BY r.requirement_text", [$curriculumId])->fetchAll();
$byRequirement = [];
foreach ($special as $row) $byRequirement[(string)$row['requirement_text']] = (int)$row['curriculum_subject_id'];
if (empty($byRequirement['CACR'])) throw new RuntimeException('Isolated BSIT fixture must include CACR.');
$protectedTables = ['students','petitions','petition_groups','subjects','curriculums','subject_prerequisites'];
$beforeCounts = [];
foreach ($protectedTables as $table) $beforeCounts[$table] = (int)query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();

$pdo->beginTransaction();
try {
    $programId = (int)query('SELECT program_id FROM curriculums WHERE curriculum_id=?',[$curriculumId])->fetchColumn();
    // The positive-path CACR fixture has no student curriculum assignment, so
    // isolate it from historical duplicate codes already present in this test
    // database. The separate assertions below still exercise ambiguous codes.
    $otherVersionDefinitions = query("SELECT d.curriculum_subject_id FROM curriculum_subject_definitions d
        JOIN curriculums c ON c.curriculum_id=d.curriculum_id
        WHERE c.program_id=? AND d.curriculum_id<>? AND UPPER(TRIM(d.subject_code)) IN
            (SELECT UPPER(TRIM(d2.subject_code)) FROM curriculum_subject_definitions d2 WHERE d2.curriculum_id=?)",
        [$programId,$curriculumId,$curriculumId])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($otherVersionDefinitions as $identityId) {
        query("UPDATE curriculum_subject_definitions SET subject_code=? WHERE curriculum_subject_id=?",
            ['SYNALT-' . (int)$identityId,(int)$identityId]);
    }
    $fixtureToken = bin2hex(random_bytes(5));
    query('INSERT INTO users(email,username,password_hash,role,is_active,email_verified_at) VALUES(?,?,?,\'student\',1,UTC_TIMESTAMP())',
        ['phase542.'.$fixtureToken.'@example.invalid','phase542.'.$fixtureToken,password_hash($fixtureToken,PASSWORD_DEFAULT)]);
    $fixtureUserId=(int)$pdo->lastInsertId();
    query('INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES(?,?,?,?,?,?)',
        [$fixtureUserId,'SYN542-'.$fixtureToken,'Synthetic','Eligibility Test',$programId,3]);
    $studentId=(int)$pdo->lastInsertId();
    if (empty($byRequirement['Fourth Year Standing'])) {
        $standingSubject = (int)query('SELECT curriculum_subject_id FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id<>? ORDER BY curriculum_subject_id DESC LIMIT 1',[$curriculumId,$byRequirement['CACR']])->fetchColumn();
        if (!$standingSubject) throw new RuntimeException('Isolated BSIT fixture needs a subject to attach synthetic Fourth Year Standing.');
        query("INSERT INTO curriculum_subject_requirements (curriculum_id,curriculum_subject_id,requirement_kind,requirement_text,review_status) VALUES (?,?,'special','Fourth Year Standing','VERIFIED')",[$curriculumId,$standingSubject]);
        $byRequirement['Fourth Year Standing']=$standingSubject;
    }
    // Isolate one disposable student's evidence, preserve the fixture through rollback.
    query('DELETE FROM student_subject_records WHERE student_id=?', [$studentId]);
    query('UPDATE curriculums SET is_active=1 WHERE curriculum_id=?', [$curriculumId]);
    query("UPDATE curriculum_subject_requirements SET review_status='VERIFIED' WHERE curriculum_id=? AND requirement_kind='special'", [$curriculumId]);
    query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_NO_PREREQUISITES' WHERE curriculum_id=?", [$curriculumId]);

    $mappings = query("SELECT curriculum_subject_id FROM curriculum_subjects WHERE curriculum_id=? AND subject_classification='required' AND curriculum_year_level BETWEEN 1 AND 3 AND curriculum_semester IN ('1st Semester','2nd Semester')", [$curriculumId])->fetchAll(PDO::FETCH_COLUMN);
    $record = static function (int $csId, string $completion, string $verification='verified') use ($studentId): void {
        query('INSERT INTO student_subject_records (student_id,curriculum_subject_id,completion_status,verification_status,verification_source) VALUES (?,?,?,?,\'manual\')', [$studentId,$csId,$completion,$verification]);
    };
    foreach ($mappings as $csId) $record((int)$csId, 'passed');
    $cacrId = $byRequirement['CACR'];
    $cacr = student_curriculum_subject_eligibility($studentId,$curriculumId,$cacrId);
    phase5_assert($cacr['eligible'], 'CACR accepts verified passes for all required Year 1 through Year 3 second-semester subjects');
    query('DELETE FROM student_subject_records WHERE student_id=? AND curriculum_subject_id=?', [$studentId,(int)$mappings[0]]);
    $record((int)$mappings[0], 'incomplete');
    $cacrMissing = student_curriculum_subject_eligibility($studentId,$curriculumId,$cacrId);
    phase5_assert(!$cacrMissing['eligible'] && count($cacrMissing['missing']) > 0, 'CACR blocks when a course is missing or incomplete (INC)');

    $target = (int)query('SELECT curriculum_subject_id FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id NOT IN (?,?) ORDER BY curriculum_subject_id LIMIT 1', [$curriculumId,$cacrId,$byRequirement['Fourth Year Standing']])->fetchColumn();
    // Keep this ordinary-prerequisite case independent of historical imported
    // requirement review items; the suite exercises unresolved requirements below.
    query('DELETE FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=?', [$curriculumId,$target]);
    $prereq = (int)$mappings[1];
    query('INSERT INTO subject_prerequisites (curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES (?,?,?)', [$curriculumId,$target,$prereq]);
    query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_WITH_PREREQUISITES' WHERE curriculum_subject_id=?", [$target]);
    query('DELETE FROM student_subject_records WHERE student_id=? AND curriculum_subject_id=?', [$studentId,$prereq]);
    $record($prereq, 'failed');
    phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'ordinary prerequisite blocks a verified failure');
    query('DELETE FROM student_subject_records WHERE student_id=? AND curriculum_subject_id=?', [$studentId,$prereq]);
    $record($prereq, 'incomplete');
    phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'ordinary prerequisite blocks INC');
    query('DELETE FROM student_subject_records WHERE student_id=? AND curriculum_subject_id=?', [$studentId,$prereq]);
    phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'missing prerequisite evidence remains pending');
    $record($prereq, 'passed', 'pending');
    phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'unverified academic evidence does not satisfy prerequisite');
    query('DELETE FROM student_subject_records WHERE student_id=? AND curriculum_subject_id=?', [$studentId,$prereq]);
    $record($prereq, 'passed');
    $ordinaryPassed = student_curriculum_subject_eligibility($studentId,$curriculumId,$target);
    phase5_assert($ordinaryPassed['eligible'], 'ordinary prerequisite accepts verified pass: ' . json_encode($ordinaryPassed, JSON_UNESCAPED_UNICODE));
    query("UPDATE curriculum_subjects SET prerequisite_verification_status='UNVERIFIED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$target]);
    $unverifiedDefinition=student_curriculum_subject_eligibility($studentId,$curriculumId,$target);
    phase5_assert(!$unverifiedDefinition['eligible'] && str_contains(implode(' ',$unverifiedDefinition['reasons']),'not been academically verified'), 'subject with an unverified prerequisite definition remains blocked');
    query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_WITH_PREREQUISITES' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$target]);
    $targetIdentity=curriculum_subject_get($target);
    $identityToken=bin2hex(random_bytes(8));
    query('INSERT INTO curriculum_document_imports(curriculum_id,program_id,curriculum_identity_sha256,source_sha256,source_filename,source_format,parser_version,imported_by,subject_count,unit_total) VALUES(?,?,?,?,?,\'docx\',?,?,?,?)',
        [$curriculumId,$programId,hash('sha256','identity-'.$identityToken),hash('sha256','source-'.$identityToken),'synthetic-phase542.docx','phase542-test',$fixtureUserId,(int)query('SELECT COUNT(*) FROM curriculum_subjects WHERE curriculum_id=?',[$curriculumId])->fetchColumn(),(float)query('SELECT COALESCE(SUM(COALESCE(d.academic_units,s.units)),0) FROM curriculum_subjects cs JOIN subjects s ON s.subject_id=cs.subject_id LEFT JOIN curriculum_subject_definitions d ON d.curriculum_subject_id=cs.curriculum_subject_id WHERE cs.curriculum_id=?',[$curriculumId])->fetchColumn()]);
    query('INSERT INTO curriculum_subject_definitions(curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,source_reference) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE subject_code=VALUES(subject_code),subject_title=VALUES(subject_title),academic_units=VALUES(academic_units)',
        [$curriculumId,$target,(string)$targetIdentity['subject_code'],(string)$targetIdentity['subject_name'],(float)$targetIdentity['units'],'Synthetic Phase 5.4.2 test']);
    query("UPDATE curriculum_subjects SET document_review_status='VERIFIED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$target]);
    curriculum_subject_require_review_after_edit($curriculumId,$target);
    phase5_assert(query('SELECT document_review_status FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id=?',[$curriculumId,$target])->fetchColumn()==='REVIEW_REQUIRED', 'editing an imported identity invalidates only that subject review');
    query("UPDATE curriculum_subjects SET document_review_status='VERIFIED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$target]);
    if ((bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='document_review_status'")->fetchColumn()) {
        query("UPDATE curriculum_subjects SET document_review_status='REVIEW_REQUIRED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$target]);
        phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'unresolved curriculum-specific subject identity remains blocked');
        query("UPDATE curriculum_subjects SET document_review_status='VERIFIED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$target]);
        $prerequisiteIdentity=curriculum_subject_get($prereq);
        query('INSERT INTO curriculum_subject_definitions(curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,source_reference) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE subject_code=VALUES(subject_code),subject_title=VALUES(subject_title),academic_units=VALUES(academic_units)',
            [$curriculumId,$prereq,(string)$prerequisiteIdentity['subject_code'],(string)$prerequisiteIdentity['subject_name'],(float)$prerequisiteIdentity['units'],'Synthetic Phase 5.4.2 prerequisite identity']);
        query("UPDATE curriculum_subjects SET document_review_status='VERIFIED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$prereq]);
        phase5_assert(student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'verified prerequisite identity plus verified pass keeps the dependent subject eligible');
        query("UPDATE curriculum_subjects SET document_review_status='REVIEW_REQUIRED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$prereq]);
        $unresolvedPrerequisiteIdentity=student_curriculum_subject_eligibility($studentId,$curriculumId,$target);
        phase5_assert(!$unresolvedPrerequisiteIdentity['eligible'] && str_contains(implode(' ',array_column($unresolvedPrerequisiteIdentity['missing'],'reason')),'not been academically verified'), 'unresolved prerequisite identity blocks an otherwise passed dependency');
        query("UPDATE curriculum_subjects SET document_review_status='VERIFIED' WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$prereq]);
    }

    $standingRequirement = query("SELECT requirement_id FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind='special' AND requirement_text LIKE '%Fourth Year Standing%' LIMIT 1",[$curriculumId,$byRequirement['Fourth Year Standing']])->fetchColumn();
    if ($standingRequirement) {
        query("UPDATE curriculum_subject_requirements SET review_status='REVIEW_REQUIRED' WHERE requirement_id=?",[(int)$standingRequirement]);
        phase5_assert(student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'unresolved Fourth Year Standing on another subject does not block a reviewed ordinary subject');
        query("UPDATE curriculum_subject_requirements SET review_status='VERIFIED' WHERE requirement_id=?",[(int)$standingRequirement]);
    }

    query("INSERT INTO curriculum_subject_requirements (curriculum_id,curriculum_subject_id,requirement_kind,requirement_text,review_status) VALUES (?,?, 'ambiguous','IT 999 or IT 888','REVIEW_REQUIRED')", [$curriculumId,$target]);
    phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'unverified ambiguous requisite blocks eligibility');
    query("DELETE FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind='ambiguous' AND requirement_text='IT 999 or IT 888'", [$curriculumId,$target]);

    $standing = student_curriculum_subject_eligibility($studentId,$curriculumId,$byRequirement['Fourth Year Standing']);
    phase5_assert(!$standing['eligible'] && str_contains(implode(' ', $standing['reasons']), 'registrar verification'), 'Fourth Year Standing remains pending without verified standing evidence');
    query('UPDATE students SET year_level=4 WHERE student_id=?', [$studentId]);
    phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$byRequirement['Fourth Year Standing'])['eligible'], 'student-editable year-level change cannot satisfy Fourth Year Standing');
    query("UPDATE curriculum_academic_notes SET review_status='VERIFIED' WHERE curriculum_id=?",[$curriculumId]);
    query('UPDATE curriculums SET is_active=0 WHERE curriculum_id=?', [$curriculumId]);
    $inactiveIdentityEligibility=student_curriculum_subject_eligibility($studentId,$curriculumId,$target);
    phase5_assert($inactiveIdentityEligibility['eligible'], 'a reviewed exact subject identity does not require curriculum activation or cohort assignment');

    $programId = (int)query('SELECT program_id FROM students WHERE student_id=?', [$studentId])->fetchColumn();
    $activeCreateDenied=false;
    try { curriculum_create($programId,'Phase 5.4.2 forbidden active test','Synthetic','2098-2099',1); }
    catch (DomainException) { $activeCreateDenied=true; }
    phase5_assert($activeCreateDenied, 'new curriculums cannot bypass the reviewed activation workflow');
    $testSubjectId = (int)query('SELECT subject_id FROM curriculum_subjects WHERE curriculum_subject_id=?', [$target])->fetchColumn();
    $testCurriculumName = 'Phase 5 isolated eligibility ' . bin2hex(random_bytes(4));
    query('INSERT INTO curriculums (program_id,curriculum_name,curriculum_version,effective_academic_year,is_active) VALUES (?,?,?, ?,1)', [$programId,$testCurriculumName,'Isolated test version','2098-2099']);
    $testCurriculumId = (int)$pdo->lastInsertId();
    query("INSERT INTO curriculum_subjects (curriculum_id,subject_id,curriculum_year_level,curriculum_semester,subject_classification,prerequisite_verification_status) VALUES (?,?,1,'1st Semester','required','VERIFIED_NO_PREREQUISITES')", [$testCurriculumId,$testSubjectId]);
    $outsideCurriculumCsId=(int)query('SELECT curriculum_subject_id FROM curriculum_subjects WHERE curriculum_id=? LIMIT 1',[$testCurriculumId])->fetchColumn();
    query('UPDATE curriculums SET is_active=1 WHERE curriculum_id=?',[$curriculumId]);
    query('INSERT INTO subject_prerequisites (curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES (?,?,?)',[$curriculumId,$target,$outsideCurriculumCsId]);
    $invalidRelationship=student_curriculum_subject_eligibility($studentId,$curriculumId,$target);
    phase5_assert(!$invalidRelationship['eligible'] && str_contains(implode(' ',$invalidRelationship['reasons']),'structurally invalid'), 'prerequisite edge to a different curriculum identity remains blocked');
    phase5_assert(str_contains(implode(' ',curriculum_activation_issues($curriculumId)),'outside this curriculum'), 'structurally invalid prerequisite edge remains a curriculum activation blocker');
    query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? AND prerequisite_curriculum_subject_id=?',[$curriculumId,$target,$outsideCurriculumCsId]);
    query('UPDATE students SET year_level=4 WHERE student_id=?', [$studentId]);
    query('INSERT INTO student_academic_profiles (student_id,curriculum_id,target_petition_year_level,target_petition_semester) VALUES (?,?,1,\'1st Semester\') ON DUPLICATE KEY UPDATE curriculum_id=VALUES(curriculum_id),target_petition_year_level=VALUES(target_petition_year_level),target_petition_semester=VALUES(target_petition_semester)', [$studentId,$testCurriculumId]);
    query("UPDATE student_academic_profiles SET curriculum_id=NULL,curriculum_assignment_status='PENDING',admission_academic_year=NULL WHERE student_id=?",[$studentId]);
    $previousYearProfile = student_petition_profile($studentId);
    phase5_assert($previousYearProfile['state']==='ready', 'program, target year, and target semester are sufficient without curriculum assignment');
    if (academic_foundation_schema_ready()) {
        $cohortYear = '2098-2099';
        query("INSERT INTO curriculum_applicable_cohorts(curriculum_id,program_id,admission_academic_year,review_status,source_reference) VALUES(?,?,?,'VERIFIED','isolated prior-year test')", [$testCurriculumId,$programId,$cohortYear]);
        query("UPDATE student_academic_profiles SET admission_academic_year=?,curriculum_assignment_status='VERIFIED' WHERE student_id=?", [$cohortYear,$studentId]);
        $previousYearProfile = student_petition_profile($studentId);
        phase5_assert($previousYearProfile['state'] === 'ready' && (int)$previousYearProfile['student']['year_level'] === 4 && (int)$previousYearProfile['profile']['target_petition_year_level'] === 1, 'a fourth-year student can retain a prior-year target without a curriculum assignment');
    } else {
        phase5_assert($previousYearProfile['state'] === 'ready', 'student eligibility does not depend on curriculum cohort schema');
    }

    query("UPDATE curriculum_subject_requirements SET review_status='REVIEW_REQUIRED' WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind='special'",[$curriculumId,$byRequirement['Fourth Year Standing']]);
    query('UPDATE curriculums SET is_active=1 WHERE curriculum_id=?', [$curriculumId]);
    query("INSERT INTO curriculum_applicable_cohorts(curriculum_id,program_id,admission_academic_year,review_status,source_reference) VALUES(?,?,?,'VERIFIED','synthetic subject-readiness test') ON DUPLICATE KEY UPDATE review_status='VERIFIED',source_reference=VALUES(source_reference)",[$curriculumId,$programId,'2098-2099']);
    query("UPDATE curriculum_academic_notes SET review_status='VERIFIED' WHERE curriculum_id=?",[$curriculumId]);
    query("UPDATE student_academic_profiles SET curriculum_id=?,admission_academic_year='2098-2099',curriculum_assignment_status='VERIFIED' WHERE student_id=?",[$curriculumId,$studentId]);
    query('INSERT INTO student_academic_profiles (student_id,curriculum_id,target_petition_year_level,target_petition_semester) VALUES (?,?,1,\'1st Semester\') ON DUPLICATE KEY UPDATE curriculum_id=VALUES(curriculum_id),target_petition_year_level=VALUES(target_petition_year_level),target_petition_semester=VALUES(target_petition_semester)', [$studentId,$curriculumId]);
    phase5_assert(student_petition_profile($studentId)['state'] === 'ready', 'unresolved subject-level standing does not block a curriculum with valid global applicability');
    phase5_assert(!student_curriculum_subject_eligibility($studentId,$curriculumId,$byRequirement['Fourth Year Standing'])['eligible'], 'the subject carrying unresolved standing remains unavailable');
    query("UPDATE student_academic_profiles SET curriculum_assignment_status='PENDING' WHERE student_id=?",[$studentId]);
    phase5_assert(student_petition_profile($studentId)['state'] === 'ready', 'unverified curriculum assignment is not a petition prerequisite');
    query("UPDATE student_academic_profiles SET curriculum_assignment_status='VERIFIED' WHERE student_id=?",[$studentId]);
    phase5_assert(!student_petition_subject_is_eligible($studentId,$testSubjectId,1), 'direct petition eligibility call cannot bypass review and applicability gates');
    $otherProgram = (int)query('SELECT program_id FROM programs WHERE program_id<>? ORDER BY program_id LIMIT 1', [(int)query('SELECT program_id FROM curriculums WHERE curriculum_id=?', [$curriculumId])->fetchColumn()])->fetchColumn();
    if ($otherProgram) {
        query('UPDATE students SET program_id=? WHERE student_id=?', [$otherProgram,$studentId]);
        phase5_assert(student_petition_profile($studentId)['state'] === 'ready'
            && !student_curriculum_subject_eligibility($studentId,$curriculumId,$target)['eligible'], 'old curriculum assignment does not gate the profile, but a cross-program subject identity remains blocked');
    }

    query("UPDATE curriculum_subjects SET document_review_status='VERIFIED',prerequisite_verification_status='VERIFIED_NO_PREREQUISITES' WHERE curriculum_id=?", [$curriculumId]);
    query("UPDATE curriculum_subject_requirements SET review_status='VERIFIED' WHERE curriculum_id=?", [$curriculumId]);
    query("UPDATE curriculum_academic_notes SET review_status='VERIFIED' WHERE curriculum_id=?", [$curriculumId]);
    $activationText = implode(' ', curriculum_activation_issues($curriculumId));
    phase5_assert(!str_contains($activationText, 'CACR'), 'tested CACR handler is recognized by the activation gate');
    phase5_assert(!str_contains($activationText, 'Fourth Year Standing'), 'curriculum activation issues exclude subject-specific standing while subject eligibility keeps that subject blocked');

    $pdo->rollBack();
    echo "PASS: all isolated academic fixture changes rolled back\n";
    $afterCounts = [];
    foreach ($protectedTables as $table) $afterCounts[$table] = (int)query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    phase5_assert($beforeCounts === $afterCounts, 'student, petition, group, subject, curriculum, and prerequisite counts are preserved after rollback');
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}
