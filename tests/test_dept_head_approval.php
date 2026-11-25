<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit('CLI only');
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/petitions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $sessionPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.runtime' . DIRECTORY_SEPARATOR . 'sessions';
    if (is_dir($sessionPath)) session_save_path($sessionPath);
    session_start();
}

echo "=== TESTING DEPARTMENT HEAD APPROVAL & VERIFICATION ===" . PHP_EOL . PHP_EOL;

$errors = [];

try {
    $deptHead = query('SELECT * FROM employees WHERE user_id = 2')->fetch();
    if (!$deptHead) throw new RuntimeException('Department Head demo account not found.');
    $deptId = (int)$deptHead['department_id'];
    $empId = (int)$deptHead['employee_id'];
    $actor = query('SELECT user_id, auth_version FROM users WHERE user_id=? AND role=?', [2, 'department_head'])->fetch();
    if (!$actor) throw new RuntimeException('Department Head user account not found.');
    $_SESSION = ['user_id'=>(int)$actor['user_id'], 'auth_version'=>(int)$actor['auth_version'], 'last_seen'=>time(), 'csrf'=>bin2hex(random_bytes(32))];

    $pair = query(
        'SELECT o.subject_id, o.semester_id
         FROM subject_offerings o
         LEFT JOIN petition_groups g ON g.subject_id=o.subject_id AND g.semester_id=o.semester_id
         JOIN subjects s ON s.subject_id=o.subject_id
         WHERE g.group_id IS NULL AND s.department_id=?
         LIMIT 1', [$deptId]
    )->fetch();
    if (!$pair) throw new RuntimeException('No unused subject offering is available for the isolated approval test.');
    $subjectId = (int)$pair['subject_id'];
    $semesterId = (int)$pair['semester_id'];

    // 1. Create a synthetic petition group for testing
    $refGroup = 'TEST-G-' . bin2hex(random_bytes(4));
    query("INSERT INTO petition_groups (reference_no, subject_id, semester_id, min_petitioners, status)
           VALUES (?, ?, ?, 1, 'pending')", [$refGroup, $subjectId, $semesterId]);
    $groupId = (int)db()->lastInsertId();
    echo "[PASS] Created test petition group ID: {$groupId}" . PHP_EOL;

    // 2. Create a synthetic petition inside the group
    $refPet = 'TEST-P-' . bin2hex(random_bytes(4));
    query("INSERT INTO petitions (reference_no, group_id, student_id, subject_id, semester_id, declared_grade, reason, status)
           VALUES (?, ?, 1, ?, ?, '5.00', 'Test petition reason', 'pending')", [$refPet, $groupId, $subjectId, $semesterId]);
    $petId = (int)db()->lastInsertId();
    echo "[PASS] Created test petition ID: {$petId}" . PHP_EOL;

    // 3. Create a synthetic petition document
    $docStorageKey = bin2hex(random_bytes(24)) . '.pdf';
    query("INSERT INTO petition_documents (petition_id, storage_key, original_filename, mime_type, file_size, sha256, status)
           VALUES (?, ?, 'grade-test.pdf', 'application/pdf', 1024, 'dummy-sha256', 'pending')",
           [$petId, $docStorageKey]);
    $docId = (int)db()->lastInsertId();
    echo "[PASS] Created test petition document ID: {$docId}" . PHP_EOL;

    // 4. Test document verification
    verify_petition_document($docId, 'verified', $empId, $deptId);
    $checkDoc = query('SELECT status, verified_by, verified_at FROM petition_documents WHERE document_id = ?', [$docId])->fetch();
    if ($checkDoc['status'] === 'verified' && (int)$checkDoc['verified_by'] === $empId && !empty($checkDoc['verified_at'])) {
        echo "[PASS] verify_petition_document() successfully marked document as VERIFIED with employee ID and timestamp." . PHP_EOL;
    } else {
        $errors[] = 'verify_petition_document() did not set correct verification fields.';
    }

    // 5. Test rejection without remarks (must fail)
    try {
        process_group_approval($groupId, 'department_head', 1, 'rejected', '', $empId, $deptId);
        $errors[] = 'process_group_approval() allowed rejection without remarks!';
    } catch (DomainException $de) {
        echo "[PASS] Rejection without remarks properly blocked: '{$de->getMessage()}'" . PHP_EOL;
    }

    // 6. Test approval by Department Head
    process_group_approval($groupId, 'department_head', 1, 'approved', 'Recommended for opening. Complies with requirements.', $empId, $deptId);
    
    // Check petition_approvals record
    $approvalRecord = query('SELECT * FROM petition_approvals WHERE group_id = ? AND sequence_no = 1', [$groupId])->fetch();
    if ($approvalRecord && $approvalRecord['status'] === 'approved' && (int)$approvalRecord['approver_id'] === $empId) {
        echo "[PASS] petition_approvals record created with status=approved and sequence_no=1." . PHP_EOL;
    } else {
        $errors[] = 'petition_approvals record missing or incorrect.';
    }

    // Check group status progressed
    $checkGroup = query('SELECT status FROM petition_groups WHERE group_id = ?', [$groupId])->fetch();
    if ($checkGroup['status'] === 'under_review') {
        echo "[PASS] petition_groups status progressed to 'under_review' for next approval stage." . PHP_EOL;
    } else {
        $errors[] = "petition_groups status expected 'under_review', got '{$checkGroup['status']}'";
    }

} catch (Throwable $e) {
    $errors[] = $e->getMessage();
    echo "[FAIL] Exception: " . $e->getMessage() . PHP_EOL;
} finally {
    if (isset($groupId)) {
        query('DELETE FROM petition_approvals WHERE group_id = ?', [$groupId]);
        if (isset($docId)) query('DELETE FROM petition_documents WHERE document_id = ?', [$docId]);
        if (isset($petId)) query('DELETE FROM petitions WHERE petition_id = ?', [$petId]);
        query('DELETE FROM petition_groups WHERE group_id = ?', [$groupId]);
        echo "[PASS] Cleaned up test fixtures in finally block." . PHP_EOL;
    }
}

echo PHP_EOL . "=== SUMMARY ===" . PHP_EOL;
if (empty($errors)) {
    echo "ALL DEPARTMENT HEAD APPROVAL & VERIFICATION TESTS PASSED!" . PHP_EOL;
    exit(0);
} else {
    echo count($errors) . " TEST(S) FAILED:" . PHP_EOL;
    foreach ($errors as $err) echo " - " . $err . PHP_EOL;
    exit(1);
}
