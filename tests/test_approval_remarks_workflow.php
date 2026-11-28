<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit('CLI only');
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/petitions.php';

function check_approval(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: {$label}\n";
}
function denied_approval(callable $action, string $message): void {
    try { $action(); } catch (DomainException $error) {
        check_approval(str_contains($error->getMessage(), $message), $message);
        return;
    }
    throw new RuntimeException('Expected denial: ' . $message);
}
function dashboard_row(string $role, int $groupId): ?array {
    foreach (executive_approval_dashboard($role)['rows'] as $row) {
        if ($row['group_id'] === $groupId) return $row;
    }
    return null;
}
function fixture_group(array $pair, array $actors): array {
    $token = bin2hex(random_bytes(6));
    query("INSERT INTO petition_groups (reference_no,subject_id,semester_id,min_petitioners,status,assigned_faculty_id)
        VALUES (?,?,?,1,'under_review',?)", ['TEST-G-' . $token,$pair['subject_id'],$pair['semester_id'],$actors['faculty_id']]);
    $groupId = (int)db()->lastInsertId();
    query("INSERT INTO petitions (reference_no,group_id,student_id,subject_id,semester_id,declared_grade,reason,status)
        VALUES (?,?,?,?,?,'5.00','Isolated workflow fixture','under_review')",
        ['TEST-P-' . $token,$groupId,$pair['student_id'],$pair['subject_id'],$pair['semester_id']]);
    $petitionId = (int)db()->lastInsertId();
    query('INSERT INTO petition_group_members (group_id,student_id,petition_id) VALUES (?,?,?)',
        [$groupId,$pair['student_id'],$petitionId]);
    foreach (['department_head','accounting','campus_director'] as $index=>$role) {
        query("INSERT INTO petition_approvals (group_id,sequence_no,approval_role,approver_id,status,remarks,acted_at)
            VALUES (?,?,?,?,'approved','Fixture prerequisite',UTC_TIMESTAMP())",
            [$groupId,$index+1,$role,$actors[$role]['employee_id']]);
    }
    query("INSERT INTO fee_assessments (petition_id,amount,currency,status,issued_by,issued_at)
        VALUES (?,'10.00','PHP','issued',?,UTC_TIMESTAMP())", [$petitionId,$actors['accounting']['employee_id']]);
    return [$groupId,$petitionId,(int)db()->lastInsertId(),$token];
}
function pay_fixture(int $assessmentId, string $token): void {
    query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,idempotency_key,status,paid_at,receipt_reference,verified_at)
        VALUES (?,'10.00','PHP','manual_or',?,?,'paid',UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",
        [$assessmentId,'TEST-OR-' . $token,'test-' . $token,'TEST-OR-' . $token]);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $actors = [];
    foreach (query("SELECT u.role,u.user_id,u.auth_version,e.employee_id
        FROM users u JOIN employees e ON e.user_id=u.user_id
        WHERE u.role IN ('department_head','accounting','campus_director','vpaa','university_president') AND u.is_active=1")->fetchAll() as $actor) {
        $actors[$actor['role']] = $actor;
    }
    foreach (PETITION_WORKFLOW as $role) check_approval(isset($actors[$role]), "Active {$role} actor available");
    $actors['faculty_id'] = (int)query("SELECT employee_id FROM employees e JOIN users u ON u.user_id=e.user_id WHERE u.role='faculty' AND u.is_active=1 LIMIT 1")->fetchColumn();
    check_approval($actors['faculty_id'] > 0, 'Instructor available');
    $pairs = query("SELECT o.subject_id,o.semester_id,MIN(en.student_id) AS student_id
        FROM subject_offerings o
        JOIN student_term_enrollments en ON en.semester_id=o.semester_id AND en.status='enrolled'
        JOIN students st ON st.student_id=en.student_id
        JOIN users u ON u.user_id=st.user_id AND u.is_active=1
        LEFT JOIN petitions p ON p.student_id=en.student_id AND p.subject_id=o.subject_id
            AND p.semester_id=o.semester_id AND p.status IN ('pending','under_review','approved')
        LEFT JOIN petition_groups g ON g.subject_id=o.subject_id AND g.semester_id=o.semester_id
        WHERE p.petition_id IS NULL AND g.group_id IS NULL
        GROUP BY o.subject_id,o.semester_id LIMIT 2")->fetchAll();
    check_approval(count($pairs) === 2, 'Two isolated offering and student pairs available');

    [$groupId,$petitionId,$assessmentId,$token] = fixture_group($pairs[0],$actors);
    $presidentBefore = executive_approval_dashboard('university_president');
    check_approval(dashboard_row('university_president',$groupId) === null, 'President cannot see group before VPAA approval');
    $_SESSION = ['user_id'=>(int)$actors['university_president']['user_id'],
        'auth_version'=>(int)$actors['university_president']['auth_version'],'last_seen'=>time()];
    denied_approval(fn()=>process_group_approval($groupId,'university_president',5,'approved','',
        (int)$actors['university_president']['employee_id']), 'not awaiting your approval stage');

    $_SESSION = ['user_id'=>(int)$actors['vpaa']['user_id'],
        'auth_version'=>(int)$actors['vpaa']['auth_version'],'last_seen'=>time()];
    denied_approval(fn()=>process_group_approval($groupId,'vpaa',4,'approved','',
        (int)$actors['vpaa']['employee_id']), 'Full payment');
    check_approval(dashboard_row('vpaa',$groupId) === null, 'Unpaid group excluded from VPAA queue');
    pay_fixture($assessmentId,$token);
    check_approval(group_fully_paid($groupId), 'Fixture full payment verified');
    check_approval(dashboard_row('vpaa',$groupId)['status'] === 'AWAITING MY APPROVAL', 'VPAA receives paid group');
    $before = executive_approval_dashboard('vpaa');
    process_group_approval($groupId,'vpaa',4,'approved','',(int)$actors['vpaa']['employee_id']);
    $stage4 = query('SELECT sequence_no,approval_role,status,remarks FROM petition_approvals WHERE group_id=? AND sequence_no=4',[$groupId])->fetch();
    check_approval((int)$stage4['sequence_no'] === 4 && $stage4['approval_role'] === 'vpaa'
        && $stage4['status'] === 'approved' && $stage4['remarks'] === '', 'Empty remarks accepted and Stage 4 recorded');
    check_approval(query('SELECT status FROM petition_groups WHERE group_id=?',[$groupId])->fetchColumn() === 'under_review', 'Group remains under review after Stage 4');
    check_approval(dashboard_row('university_president',$groupId)['status'] === 'AWAITING MY APPROVAL', 'President receives group after Stage 4');
    $presidentPending = executive_approval_dashboard('university_president');
    check_approval($presidentPending['awaiting'] === $presidentBefore['awaiting']+1
        && $presidentPending['affected'] === $presidentBefore['affected']+1,
        'President pending and affected counters advance after Stage 4');
    $after = executive_approval_dashboard('vpaa');
    check_approval($after['awaiting'] === $before['awaiting']-1 && $after['acted'] === $before['acted']+1
        && $after['affected'] === $before['affected']-1, 'VPAA counters advance after action');
    denied_approval(fn()=>process_group_approval($groupId,'vpaa',4,'approved','again',
        (int)$actors['vpaa']['employee_id']), 'not awaiting your approval stage');
    $_SESSION = ['user_id'=>(int)$actors['university_president']['user_id'],
        'auth_version'=>(int)$actors['university_president']['auth_version'],'last_seen'=>time()];
    process_group_approval($groupId,'university_president',5,'approved',PETITION_APPROVAL_SUGGESTIONS[1],
        (int)$actors['university_president']['employee_id']);
    check_approval(query('SELECT remarks FROM petition_approvals WHERE group_id=? AND sequence_no=5',[$groupId])->fetchColumn()
        === PETITION_APPROVAL_SUGGESTIONS[1], 'Suggested approval remark stored at Stage 5');
    check_approval(query('SELECT status FROM petition_groups WHERE group_id=?',[$groupId])->fetchColumn() === 'approved'
        && query('SELECT status FROM petitions WHERE petition_id=?',[$petitionId])->fetchColumn() === 'approved', 'Stage 5 completes final approval');
    $presidentActed = executive_approval_dashboard('university_president');
    check_approval($presidentActed['awaiting'] === $presidentPending['awaiting']-1
        && $presidentActed['acted'] === $presidentPending['acted']+1
        && $presidentActed['affected'] === $presidentPending['affected']-1,
        'President counters advance after final approval');
    check_approval(dashboard_row('vpaa',$groupId) !== null && dashboard_row('university_president',$groupId) !== null,
        'Prior approvers retain historical visibility');
    check_approval((int)query('SELECT assigned_faculty_id FROM petition_groups WHERE group_id=?',[$groupId])->fetchColumn()
        === $actors['faculty_id'] && (int)query('SELECT COUNT(*) FROM petition_group_members WHERE group_id=?',[$groupId])->fetchColumn() === 1
        && group_fully_paid($groupId), 'Instructor, member, and payment retained');

    [$rejectedGroup,$rejectedPetition,$rejectedAssessment,$rejectedToken] = fixture_group($pairs[1],$actors);
    pay_fixture($rejectedAssessment,$rejectedToken);
    $_SESSION = ['user_id'=>(int)$actors['vpaa']['user_id'],
        'auth_version'=>(int)$actors['vpaa']['auth_version'],'last_seen'=>time()];
    process_group_approval($rejectedGroup,'vpaa',4,'approved','Custom approval remarks',
        (int)$actors['vpaa']['employee_id']);
    check_approval(query('SELECT remarks FROM petition_approvals WHERE group_id=? AND sequence_no=4',[$rejectedGroup])->fetchColumn()
        === 'Custom approval remarks', 'Custom approval remark stored');
    $_SESSION = ['user_id'=>(int)$actors['university_president']['user_id'],
        'auth_version'=>(int)$actors['university_president']['auth_version'],'last_seen'=>time()];
    foreach (['','   ',PETITION_APPROVAL_SUGGESTIONS[0]] as $reason) {
        denied_approval(fn()=>process_group_approval($rejectedGroup,'university_president',5,'rejected',$reason,
            (int)$actors['university_president']['employee_id']), 'Please provide a reason for rejecting this petition.');
    }
    process_group_approval($rejectedGroup,'university_president',5,'rejected','Missing required documentation',
        (int)$actors['university_president']['employee_id']);
    check_approval(query('SELECT status FROM petition_groups WHERE group_id=?',[$rejectedGroup])->fetchColumn() === 'rejected',
        'Valid reason rejects group');
    denied_approval(fn()=>process_group_approval($rejectedGroup,'university_president',5,'approved','',
        (int)$actors['university_president']['employee_id']), 'Rejected petition groups cannot be approved again');
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Fixture transaction rolled back.\n";
}
exit($exitCode ?? 0);
