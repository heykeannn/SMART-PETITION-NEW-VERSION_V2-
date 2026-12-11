<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/paos.php';
require_once dirname(__DIR__) . '/app/academic_evidence.php';
if (env('DB_DATABASE') !== 'evsu_dept_eligibility_test_20261207') throw new RuntimeException('Use the isolated eligibility test database only.');
$storage = upload_directory();
$token = bin2hex(random_bytes(4));
$checks = 0;
function eligibility_check(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $checks++;
    echo 'PASS: ' . $label . PHP_EOL;
}
function eligibility_denied(callable $action, string $message): void {
    try { $action(); } catch (DomainException $error) {
        eligibility_check(str_contains($error->getMessage(), $message), 'Blocked: ' . $message);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
}
function eligibility_student(string $label, bool $enrolled = true): int {
    global $token;
    $name = 'elig_' . $token . '_' . $label;
    query("INSERT INTO users(email,username,password_hash,role,is_active,email_verified_at) VALUES (?,?,?,'student',1,UTC_TIMESTAMP())",
        [$name.'@example.test',$name,password_hash('SyntheticOnly!123',PASSWORD_DEFAULT)]);
    $userId = (int)db()->lastInsertId();
    query('INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,?,?,?,1,2)',
        [$userId,'ELIG-'.$token.'-'.$label,'Synthetic',$label]);
    $studentId = (int)db()->lastInsertId();
    if ($enrolled) query("INSERT INTO student_term_enrollments(student_id,semester_id,verified_at,status) VALUES (?,12,UTC_TIMESTAMP(),'enrolled')",[$studentId]);
    return $studentId;
}
function eligibility_file(): array {
    global $storage;
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lV8AAAAASUVORK5CYII=', true);
    $key = bin2hex(random_bytes(24)) . '.png';
    file_put_contents($storage . '/' . $key, $bytes);
    return [$key, strlen($bytes), hash('sha256', $bytes)];
}
function eligibility_group(string $label, int $subjectId, int $identityId, int $configurationId, array $studentIds,
    bool $withPrerequisite, string $targetStatus = 'verified', string $prerequisiteOutcome = 'passed', bool $assigned = true): array {
    global $token;
    query("INSERT INTO petition_groups(reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners,status,assigned_faculty_id)
        VALUES (?,?,?,?,1,'pending',?)",['ELIG-G-'.$token.'-'.$label,$subjectId,$identityId,7,$assigned ? 20 : null]);
    $groupId = (int)db()->lastInsertId();
    $petitions = [];
    foreach ($studentIds as $studentId) {
        query("INSERT INTO petitions(reference_no,group_id,student_id,subject_id,program_subject_identity_id,semester_id,declared_grade,prerequisite_configuration_id,status)
            VALUES (?,?,?,?,?,7,'5.0',?,'pending')",
            ['ELIG-P-'.$token.'-'.$label.'-'.$studentId,$groupId,$studentId,$subjectId,$identityId,$configurationId]);
        $petitionId = (int)db()->lastInsertId();
        $petitions[] = $petitionId;
        query('INSERT INTO petition_group_members(group_id,student_id,petition_id) VALUES (?,?,?)',[$groupId,$studentId,$petitionId]);
        [$key,$size,$hash] = eligibility_file();
        query("INSERT INTO petition_documents(petition_id,storage_key,original_filename,mime_type,file_size,sha256,status,verified_by,verified_at)
            VALUES (?,?,?,'image/png',?,?,?,?,?)",
            [$petitionId,$key,'synthetic-target-5.0.png',$size,$hash,$targetStatus,$targetStatus === 'verified' ? 15 : null,$targetStatus === 'verified' ? gmdate('Y-m-d H:i:s') : null]);
        $documentId = (int)db()->lastInsertId();
        query('INSERT INTO petition_document_ocr_claims(document_id,extracted_json) VALUES (?,?)',
            [$documentId,json_encode(['code'=>$identityId === 22 ? 'CCNA 223' : 'SYN 103','grade'=>'5.0','ambiguous'=>false],JSON_THROW_ON_ERROR)]);
        if ($withPrerequisite) {
            [$proofKey,$proofSize,$proofHash] = eligibility_file();
            $verified = $prerequisiteOutcome !== 'pending';
            query("INSERT INTO academic_proofs(student_id,storage_key,original_filename,mime_type,file_size,sha256,verification_status,evidence_purpose)
                VALUES (?,?,?,?,?,?,?,'subject_record')",
                [$studentId,$proofKey,'synthetic-prerequisite.png','image/png',$proofSize,$proofHash,$verified ? 'verified' : 'pending']);
            $proofId = (int)db()->lastInsertId();
            query("INSERT INTO student_subject_records(student_id,program_subject_identity_id,recorded_grade,completion_status,verification_status,verification_source)
                VALUES (?,33,?,?,?,'manual')",
                [$studentId,$prerequisiteOutcome === 'failed' ? '5.0' : '2.0',$prerequisiteOutcome === 'pending' ? 'not_started' : $prerequisiteOutcome,$verified ? 'verified' : 'pending']);
            $recordId = (int)db()->lastInsertId();
            query('INSERT INTO academic_proof_records(proof_id,record_id) VALUES (?,?)',[$proofId,$recordId]);
            query('INSERT INTO petition_prerequisite_evidence(petition_id,proof_id,program_subject_identity_id) VALUES (?,?,33)',[$petitionId,$proofId]);
        }
    }
    return ['group'=>$groupId,'petitions'=>$petitions];
}

$head = query("SELECT u.user_id,u.auth_version,e.employee_id,e.department_id FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.username='synthetic_department_head'")->fetch();
eligibility_check((bool)$head && (int)$head['department_id'] === 1, 'Synthetic Department Head has Computer Department scope');
$_SESSION = ['user_id'=>(int)$head['user_id'],'auth_version'=>(int)$head['auth_version'],'last_seen'=>time()];
eligibility_check((current_user()['role'] ?? '') === 'department_head', 'Authenticated Department Head actor');
eligibility_check(petition_submission_schema_ready(), 'Current petition/evidence schema available');
eligibility_check(petition_grade_preliminary_result('5.0','target')['state'] === 'failed_target', 'Target grade 5.0 meets the failed-subject submission rule');
eligibility_check(petition_grade_preliminary_result('3.0','target')['state'] !== 'failed_target', 'Passing target grade is not a failed-subject petition');
eligibility_check(petition_grade_preliminary_result('1.0','prerequisite')['state'] === 'passed'
    && petition_grade_preliminary_result('3.0','prerequisite')['state'] === 'passed', 'Prerequisite passing boundaries are 1.0 through 3.0');
eligibility_check(petition_grade_preliminary_result('3.1','prerequisite')['state'] !== 'passed'
    && petition_grade_preliminary_result('5.0','prerequisite')['state'] !== 'passed', 'Failed and out-of-range prerequisites do not pass');
query('INSERT IGNORE INTO faculty_subjects(faculty_id,subject_id) VALUES (20,22),(20,36)');
$approve = static fn(int $id) => process_group_approval($id,'department_head',1,'approved','Verified academic evidence',
    (int)$head['employee_id'],(int)$head['department_id']);

$preActions = eligibility_group('pre-actions',22,22,32,[eligibility_student('pre-actions')],true,'pending','pending',false);
$preDocument = (int)query('SELECT d.document_id FROM petition_documents d JOIN petitions p ON p.petition_id=d.petition_id WHERE p.group_id=?',[$preActions['group']])->fetchColumn();
$preProof = (int)query('SELECT pe.proof_id FROM petition_prerequisite_evidence pe JOIN petitions p ON p.petition_id=pe.petition_id WHERE p.group_id=?',[$preActions['group']])->fetchColumn();
verify_petition_document($preDocument,'verified',(int)$head['employee_id'],(int)$head['department_id']);
eligibility_check(query('SELECT status FROM petitions WHERE petition_id=?',[$preActions['petitions'][0]])->fetchColumn() === 'pending', 'Target evidence verification leaves petition Pending');
academic_evidence_review($preProof,'verified','Synthetic original shows prerequisite grade 2.0','passed');
eligibility_check(query('SELECT status FROM petitions WHERE petition_id=?',[$preActions['petitions'][0]])->fetchColumn() === 'pending', 'Prerequisite verification leaves petition Pending');
assign_group_instructor($preActions['group'],20);
eligibility_check(query('SELECT status FROM petitions WHERE petition_id=?',[$preActions['petitions'][0]])->fetchColumn() === 'pending'
    && query('SELECT status FROM petition_groups WHERE group_id=?',[$preActions['group']])->fetchColumn() === 'pending'
    && (int)query('SELECT COUNT(*) FROM petition_approvals WHERE group_id=?',[$preActions['group']])->fetchColumn() === 0, 'Instructor assignment leaves petition and group Pending with no decision');

$single = eligibility_student('single');
$crossTerm = eligibility_group('cross-term',22,22,32,[$single],true);
eligibility_check(count(eligible_group_members($crossTerm['group'])) === 1, 'Cross-term verified enrollment counts once for PET-2026-0006 pattern');
$approve($crossTerm['group']);
eligibility_check(query('SELECT status FROM petition_groups WHERE group_id=?',[$crossTerm['group']])->fetchColumn() === 'under_review', 'Group forwarded to Accounting');
eligibility_check(query('SELECT status FROM petitions WHERE petition_id=?',[$crossTerm['petitions'][0]])->fetchColumn() === 'approved', 'Eligible individual petition approved by explicit decision');
eligibility_check((int)query("SELECT COUNT(*) FROM petition_approvals WHERE group_id=? AND sequence_no=1 AND status='approved'",[$crossTerm['group']])->fetchColumn() === 1, 'Explicit Department Head approval recorded');
eligibility_check((int)query("SELECT assigned_faculty_id FROM petition_groups WHERE group_id=?",[$crossTerm['group']])->fetchColumn() === 20, 'Assigned instructor preserved');
$document = paos_document($crossTerm['group']);
eligibility_check($document && (int)$document['current_version'] === 1 && $document['status'] !== 'generation_failed', 'Initial PAOS V1 generated');
eligibility_check((int)query("SELECT COUNT(*) FROM notifications WHERE group_id=? AND notification_type='petition_department_approved'",[$crossTerm['group']])->fetchColumn() === 1, 'Eligible student notified once');
eligibility_check((int)accounting_group($crossTerm['group'])['group_id'] === $crossTerm['group'], 'Accounting can load forwarded group');
eligibility_denied(fn()=>$approve($crossTerm['group']),'not awaiting');
eligibility_check((int)query('SELECT COUNT(*) FROM petition_approvals WHERE group_id=?',[$crossTerm['group']])->fetchColumn() === 1
    && (int)query('SELECT COUNT(*) FROM paos_document_versions WHERE paos_id=?',[$document['paos_id']])->fetchColumn() === 1, 'Duplicate decision does not add approval or PAOS');

$noPrerequisite = eligibility_group('no-prerequisite',36,36,49,[eligibility_student('none')],false);
$approve($noPrerequisite['group']);
eligibility_check((int)paos_document($noPrerequisite['group'])['current_version'] === 1
    && query('SELECT status FROM petitions WHERE petition_id=?',[$noPrerequisite['petitions'][0]])->fetchColumn() === 'approved', 'Verified target with no configured prerequisites approves and generates PAOS');

$failed = eligibility_group('failed-prerequisite',22,22,32,[eligibility_student('failed')],true,'verified','failed');
eligibility_denied(fn()=>$approve($failed['group']),'Every submitted prerequisite');
$missingLink = eligibility_group('missing-link',22,22,32,[eligibility_student('missing-link')],false);
eligibility_denied(fn()=>$approve($missingLink['group']),'required prerequisite evidence link');
$unverified = eligibility_group('unverified-target',22,22,32,[eligibility_student('unverified')],true,'pending');
eligibility_denied(fn()=>$approve($unverified['group']),'target-subject evidence');
$unverifiedPrerequisite = eligibility_group('unverified-prerequisite',22,22,32,[eligibility_student('unverified-pre')],true,'verified','pending');
eligibility_denied(fn()=>$approve($unverifiedPrerequisite['group']),'Every submitted prerequisite');
$missingInstructor = eligibility_group('missing-instructor',22,22,32,[eligibility_student('no-instructor')],true,'verified','passed',false);
eligibility_denied(fn()=>$approve($missingInstructor['group']),'assign an instructor');

$multiple = eligibility_group('multiple',22,22,32,[eligibility_student('multi-a'),eligibility_student('multi-b')],true);
$approve($multiple['group']);
eligibility_check((int)query("SELECT COUNT(*) FROM petitions WHERE group_id=? AND status='approved'",[$multiple['group']])->fetchColumn() === 2, 'Two eligible individual petitions approve together');
eligibility_check((int)query("SELECT COUNT(*) FROM notifications WHERE group_id=? AND notification_type='petition_department_approved'",[$multiple['group']])->fetchColumn() === 2, 'Two eligible students notified');

$mixed = eligibility_group('mixed',22,22,32,[eligibility_student('mixed-good'),eligibility_student('mixed-off',false)],true);
eligibility_check(count(eligible_group_members($mixed['group'])) === 1, 'Mixed group identifies only one eligible member');
eligibility_denied(fn()=>$approve($mixed['group']),'One or more petitioners no longer meet');
eligibility_check((int)query("SELECT COUNT(*) FROM petitions WHERE group_id=? AND status='pending'",[$mixed['group']])->fetchColumn() === 2
    && (int)query('SELECT COUNT(*) FROM petition_approvals WHERE group_id=?',[$mixed['group']])->fetchColumn() === 0, 'Mixed group stays unchanged atomically');

$rejection = eligibility_group('reject',36,36,49,[eligibility_student('reject')],false);
$reject = static fn(string $remarks) => process_group_approval($rejection['group'],'department_head',1,'rejected',$remarks,(int)$head['employee_id'],(int)$head['department_id']);
eligibility_denied(fn()=>$reject(''),'provide a reason');
eligibility_denied(fn()=>$reject('Approved'),'provide a reason');
$reject('Original evidence does not establish the claimed subject result.');
eligibility_check(query('SELECT status FROM petition_groups WHERE group_id=?',[$rejection['group']])->fetchColumn() === 'rejected'
    && query('SELECT status FROM petitions WHERE petition_id=?',[$rejection['petitions'][0]])->fetchColumn() === 'rejected'
    && (int)query("SELECT COUNT(*) FROM petition_approvals WHERE group_id=? AND status='rejected'",[$rejection['group']])->fetchColumn() === 1, 'Explicit rejection with valid remarks records one rejection');

$superadmin = query("SELECT user_id,auth_version FROM users WHERE username='synthetic_superadmin'")->fetch();
$_SESSION = ['user_id'=>(int)$superadmin['user_id'],'auth_version'=>(int)$superadmin['auth_version'],'last_seen'=>time()];
eligibility_denied(fn()=>$approve($mixed['group']),'not authorized for this approval role');
$_SESSION = ['user_id'=>(int)$head['user_id'],'auth_version'=>(int)$head['auth_version'],'last_seen'=>time()];

$browserReady = eligibility_group('browser-ready',22,22,32,[eligibility_student('browser')],true);
echo 'BROWSER_READY_GROUP=' . $browserReady['group'] . PHP_EOL;
$browserReject = eligibility_group('browser-reject',36,36,49,[eligibility_student('browser-reject')],false);
echo 'BROWSER_REJECT_GROUP=' . $browserReject['group'] . PHP_EOL;
echo "{$checks} isolated eligibility and approval checks passed.\n";
