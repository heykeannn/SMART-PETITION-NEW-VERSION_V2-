<?php
declare(strict_types=1);
/**
 * Focused acceptance test: Super Admin Open Subject vs Student Available Subject.
 *
 * Reproduces the reported bug where Super Admin showed open BSIT subjects while
 * Student Apply for Petition showed none. Uses the real active database read-only
 * for the primary assertions, and rolled-back transactions for write-based cases
 * (close/reopen, same-code distinct titles, cross-program protection). No record
 * is permanently modified.
 *
 * Run: php tests/test_open_subject_visibility_fix.php
 */
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';
require_once dirname(__DIR__) . '/app/active_petition_subjects.php';
require_once dirname(__DIR__) . '/app/academic_setup.php';
require_once dirname(__DIR__) . '/app/academic_evidence.php';

$studentId = 1;          // DEMO-STU-001, BSIT (program 1)
$programId = 1;          // BSIT
$passed = 0; $failed = 0; $blocked = 0;

function check(bool $ok, string $message): void {
    global $passed, $failed;
    if ($ok) { $passed++; echo "[PASS] $message\n"; }
    else { $failed++; echo "[FAIL] $message\n"; }
}
function info(string $message): void { echo "[INFO] $message\n"; }

// ---------------------------------------------------------------- schema gate
check(standalone_program_subject_identity_schema_ready(), 'Standalone identity schema is ready');
check(active_petition_subject_schema_ready(), 'Active petition availability schema (migration 042) is ready');

$studentRow = query('SELECT * FROM students WHERE student_id=? AND is_deleted=0', [$studentId])->fetch();
check((bool) $studentRow, "Student #$studentId exists");
check((int) ($studentRow['program_id'] ?? 0) === $programId, "Student #$studentId belongs to BSIT (program $programId)");
check(student_has_verified_enrollment($studentId), 'Student has verified enrollment');

$profile = student_petition_profile($studentId);
check(($profile['state'] ?? '') === 'ready', 'Student petition profile resolves to ready');
$student = $profile['student'];

// ------------------------------------------------------ Super Admin open set
// Composite key: program | subject | identity | term. Never subject_id alone.
$openOfferings = query(
    "SELECT pa.program_id, pa.subject_id, pa.semester_id, i.program_subject_identity_id,
            s.subject_code, s.subject_name, i.subject_title
     FROM program_subject_petition_availability pa
     JOIN subjects s ON s.subject_id=pa.subject_id
     JOIN subject_programs sp ON sp.subject_id=s.subject_id AND sp.program_id=pa.program_id
     JOIN program_subject_identities i ON i.subject_id=s.subject_id AND i.program_id=pa.program_id
     WHERE pa.status='OPEN' AND pa.program_id=?
     ORDER BY s.subject_code, i.subject_title, i.program_subject_identity_id",
    [$programId]
)->fetchAll();

info('Super Admin OPEN offerings for BSIT: ' . count($openOfferings));
foreach ($openOfferings as $o) {
    info(sprintf('  %s | subject=%d identity=%d term=%d | master="%s" identity_title="%s"',
        $o['subject_code'], $o['subject_id'], $o['program_subject_identity_id'], $o['semester_id'],
        $o['subject_name'], $o['subject_title']));
}
check(count($openOfferings) > 0, 'Super Admin reports at least one OPEN BSIT offering');

// ---------------------------------------------------- student available set
$rawStudentRows = student_standalone_petition_subjects($studentId, true);
$studentRows = array_values(array_filter(
    $rawStudentRows,
    static fn(array $row): bool => petition_preliminary_application_eligibility($row, $studentId)['eligible']
));

$studentKeyed = [];
foreach ($studentRows as $row) {
    $key = (int) $row['subject_id'] . '|' . (int) $row['curriculum_subject_id'] . '|' . (int) $row['semester_id'];
    $studentKeyed[$key] = $row;
}
info('Student eligible offerings: ' . count($studentRows));
foreach ($studentRows as $row) {
    info(sprintf('  %s | subject=%d identity=%d term=%d | "%s"',
        $row['subject_code'], $row['subject_id'], $row['curriculum_subject_id'], $row['semester_id'], $row['subject_name']));
}

// Every open offering (exact identity+term) must be selectable by the student.
$missing = [];
foreach ($openOfferings as $o) {
    $key = (int) $o['subject_id'] . '|' . (int) $o['program_subject_identity_id'] . '|' . (int) $o['semester_id'];
    if (!isset($studentKeyed[$key])) {
        $missing[] = sprintf('%s identity=%d term=%d', $o['subject_code'], $o['program_subject_identity_id'], $o['semester_id']);
    }
}
check($missing === [], 'Every Super Admin OPEN offering appears in Student Apply' . ($missing ? ' (missing: ' . implode('; ', $missing) . ')' : ''));

// Reported subjects IT 113 (identity 54) and IT 313 (identity 16), active term 2.
foreach ([['IT 113', 54], ['IT 313', 16]] as [$code, $identity]) {
    $found = null;
    foreach ($studentRows as $row) {
        if ((int) $row['curriculum_subject_id'] === $identity) { $found = $row; break; }
    }
    check($found !== null, "$code (identity $identity) is visible to the eligible student");
    if ($found) {
        check((string) $found['subject_code'] === $code, "$code identity $identity renders the correct code");
        check((int) $found['semester_id'] === 2, "$code identity $identity resolves the open active term (semester 2)");
        check(petition_preliminary_application_eligibility($found, $studentId)['eligible'], "$code identity $identity passes preliminary eligibility");
    }
}

// --------------------------------------------------- Grade Verification path
$resolverOk = true; $resolverDetail = '';
foreach ($openOfferings as $o) {
    try {
        $resolved = petition_application_offering($student, [
            'subject' => (int) $o['subject_id'],
            'curriculum_subject_id' => (int) $o['program_subject_identity_id'],
            'semester' => (int) $o['semester_id'],
            'academic_year' => (string) ($o['academic_year'] ?? ''),
        ]);
        if ((int) $resolved['curriculum_subject_id'] !== (int) $o['program_subject_identity_id']) { $resolverOk = false; $resolverDetail = 'identity mismatch'; }
    } catch (Throwable $e) {
        $resolverOk = false;
        $resolverDetail = $e->getMessage();
    }
}
check($resolverOk, 'Selected open offering resolves to the same identity/term for Grade Verification' . ($resolverOk ? '' : " ($resolverDetail)"));

// ------------------------------------------- employee-data exposure guard
$sensitive = ['email', 'password_hash', 'employee_id', 'user_id', 'reviewed_by', 'reviewed_at', 'source_reference'];
$leaked = [];
foreach ($studentRows as $row) {
    foreach ($sensitive as $field) {
        if (array_key_exists($field, $row)) $leaked[$field] = true;
    }
}
check($leaked === [], 'Student offering payload exposes no employee/account fields' . ($leaked ? ' (leaked: ' . implode(',', array_keys($leaked)) . ')' : ''));

// =========================================================== WRITE CASES
// All writes below occur inside transactions that are rolled back.
$availabilityCountBefore = (int) query('SELECT COUNT(*) FROM program_subject_petition_availability')->fetchColumn();
$subjectCountBefore = (int) query('SELECT COUNT(*) FROM subjects')->fetchColumn();
$identityCountBefore = (int) query('SELECT COUNT(*) FROM program_subject_identities')->fetchColumn();

// --- Close / Reopen identity 16 (IT 313) -----------------------------------
db()->beginTransaction();
try {
    query("UPDATE program_subject_petition_availability SET status='CLOSED',closed_at=UTC_TIMESTAMP() WHERE program_id=? AND subject_id=16", [$programId]);
    $afterClose = array_values(array_filter(student_standalone_petition_subjects($studentId, true),
        static fn(array $r): bool => petition_preliminary_application_eligibility($r, $studentId)['eligible']));
    $closedVisible = false;
    foreach ($afterClose as $r) if ((int) $r['curriculum_subject_id'] === 16) $closedVisible = true;
    check(!$closedVisible, 'Closing IT 313 removes it from Student Apply');

    query("UPDATE program_subject_petition_availability SET status='OPEN',closed_at=NULL WHERE program_id=? AND subject_id=16", [$programId]);
    $afterReopen = array_values(array_filter(student_standalone_petition_subjects($studentId, true),
        static fn(array $r): bool => petition_preliminary_application_eligibility($r, $studentId)['eligible']));
    $reopenedVisible = false;
    foreach ($afterReopen as $r) if ((int) $r['curriculum_subject_id'] === 16) $reopenedVisible = true;
    check($reopenedVisible, 'Reopening IT 313 restores it in Student Apply');
} finally {
    db()->rollBack();
}

// --- Multiple open offerings appear together --------------------------------
$together = array_values(array_filter(student_standalone_petition_subjects($studentId, true),
    static fn(array $r): bool => petition_preliminary_application_eligibility($r, $studentId)['eligible']));
$openIdentityIds = array_map(static fn(array $o): int => (int) $o['program_subject_identity_id'], $openOfferings);
$togetherIdentityIds = array_map(static fn(array $r): int => (int) $r['curriculum_subject_id'], $together);
$allTogether = array_diff($openIdentityIds, $togetherIdentityIds) === [];
check($allTogether, 'All currently open BSIT offerings appear together in one Student Apply result');

// --- Same code, different title, independently selectable -------------------
db()->beginTransaction();
try {
    // Canonical subjects are unique by code, so the legitimate same-code/different-title
    // case lives at the exact identity layer. Subject 54 is already OPEN for BSIT.
    query("INSERT INTO program_subject_identities(program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status,source_reference)
           VALUES(?,'54','IT 113','Introduction to Computing','3.0','3.0','0.0','UNVERIFIED','synthetic acceptance')", [$programId]);
    $syntheticIdentityId = (int) db()->lastInsertId();
    query('INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,year_level,accepts_petitions,is_regular_offered,min_petitioners)
           VALUES(?,2,1,1,0,1)', [$syntheticIdentityId]);

    $withSynthetic = array_values(array_filter(student_standalone_petition_subjects($studentId, true),
        static fn(array $r): bool => petition_preliminary_application_eligibility($r, $studentId)['eligible']));
    $it113 = array_values(array_filter($withSynthetic, static fn(array $r): bool => (string) $r['subject_code'] === 'IT 113'));
    $it113Identities = array_map(static fn(array $r): int => (int) $r['curriculum_subject_id'], $it113);
    $it113Titles = array_map(static fn(array $r): string => (string) $r['subject_name'], $it113);
    check(count($it113) >= 2, 'Two distinct IT 113 subjects render together');
    check(in_array(54, $it113Identities, true) && in_array($syntheticIdentityId, $it113Identities, true),
        'Both IT 113 exact identities remain independently selectable');
    check(count(array_unique($it113Titles)) === count($it113Titles), 'Distinct IT 113 titles are not collapsed into one row');
} finally {
    db()->rollBack();
}

// --- Other academic program is protected ------------------------------------
db()->beginTransaction();
try {
    $otherProgramId = (int) query('SELECT program_id FROM programs WHERE program_id<>? AND is_active=1 ORDER BY program_id LIMIT 1', [$programId])->fetchColumn();
    query("INSERT INTO subjects(subject_code,subject_name,units,department_id,is_active) VALUES('SYN 990','Synthetic Other Program Subject','3.0',1,1)");
    $foreignSubjectId = (int) db()->lastInsertId();
    query('INSERT INTO subject_programs(program_id,subject_id) VALUES(?,?)', [$otherProgramId, $foreignSubjectId]);
    query("INSERT INTO program_subject_identities(program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status,source_reference)
           VALUES(?,'$foreignSubjectId','SYN 990','Synthetic Other Program Subject','3.0','2.0','3.0','UNVERIFIED','synthetic acceptance')", [$otherProgramId]);
    $foreignIdentityId = (int) db()->lastInsertId();
    query('INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,year_level,accepts_petitions,is_regular_offered,min_petitioners)
           VALUES(?,2,1,1,0,1)', [$foreignIdentityId]);
    query("INSERT INTO program_subject_petition_availability(program_id,subject_id,status,semester_id,opened_at,opened_by)
           VALUES(?,?,'OPEN',2,UTC_TIMESTAMP(),3)", [$otherProgramId, $foreignSubjectId]);

    $bsitRows = student_standalone_petition_subjects($studentId, true);
    $foreignVisible = false;
    foreach ($bsitRows as $r) if ((int) $r['subject_id'] === $foreignSubjectId) $foreignVisible = true;
    check(!$foreignVisible, 'A BSIT student cannot see an offering opened for another program');
} finally {
    db()->rollBack();
}

// --- No persistent writes ---------------------------------------------------
$availabilityCountAfter = (int) query('SELECT COUNT(*) FROM program_subject_petition_availability')->fetchColumn();
$subjectCountAfter = (int) query('SELECT COUNT(*) FROM subjects')->fetchColumn();
$identityCountAfter = (int) query('SELECT COUNT(*) FROM program_subject_identities')->fetchColumn();
check($availabilityCountBefore === $availabilityCountAfter, 'Availability rows unchanged after rolled-back tests');
check($subjectCountBefore === $subjectCountAfter, 'Subject rows unchanged after rolled-back tests');
check($identityCountBefore === $identityCountAfter, 'Identity rows unchanged after rolled-back tests');

// -------------------------------------------------------------------- summary
echo "\n=== Test Summary ===\n";
echo "Passed: $passed\nFailed: $failed\nBlocked: $blocked\n";
if ($failed > 0) { exit(1); }
echo "\nAll focused acceptance checks passed.\n";
