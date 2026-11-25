<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Demo password update refused: CLI only.\n");
}

require_once dirname(__DIR__) . '/app/config.php';

if (!in_array(env('APP_ENV'), ['local', 'test'], true)) {
    fwrite(STDERR, "Demo password update refused: APP_ENV must be local or test.\n");
    exit(1);
}
if (!in_array('--confirm', $argv, true)) {
    fwrite(STDERR, "Demo password update refused: pass --confirm to continue.\n");
    exit(1);
}

$password = getenv('DEMO_ACCOUNT_PASSWORD');
if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Demo password update refused: set a temporary DEMO_ACCOUNT_PASSWORD environment variable (12-72 characters).\n");
    exit(1);
}
$hash = password_hash($password, PASSWORD_DEFAULT);

$pdo = db();
$accounts = query("SELECT user_id, role, email
                   FROM users
                   WHERE role <> 'student' AND email LIKE '%@example.test'
                   ORDER BY user_id")->fetchAll();

if (!$accounts) {
    echo "No non-student @example.test demo accounts found; nothing changed." . PHP_EOL;
    exit;
}

$stmt = $pdo->prepare("UPDATE users 
                       SET password_hash = ?, 
                           must_change_password = 1,
                           auth_version = auth_version + 1
                       WHERE role <> 'student' AND email LIKE '%@example.test'");
$stmt->execute([$hash]);

$updatedCount = $stmt->rowCount();
unset($password, $hash);

echo "Updated {$updatedCount} demo employee/admin account(s); password was not displayed." . PHP_EOL;
foreach ($accounts as $account) {
    echo sprintf("ID: %d | Role: %s | Email: %s\n", $account['user_id'], $account['role'], $account['email']);
}
echo PHP_EOL;

// Ensure at least one sample petition group exists for testing Dept Head review
$existingGroup = query("SELECT group_id FROM petition_groups WHERE subject_id = 1 AND semester_id = 1")->fetch();

if (!$existingGroup) {
    // Create demo group
    $groupRef = 'EVSU-G-DEMO101';
    query("INSERT INTO petition_groups (reference_no, subject_id, semester_id, min_petitioners, status)
           VALUES (?, 1, 1, 1, 'pending')", [$groupRef]);
    $groupId = (int)$pdo->lastInsertId();

    // Create demo petition under this group
    $petRef = 'EVSU-P-DEMO001';
    query("INSERT INTO petitions (reference_no, group_id, student_id, subject_id, semester_id, declared_grade, reason, status)
           VALUES (?, ?, 1, 1, 1, '5.00', 'Requesting to retake DEMO-IT101 as a prerequisite for next semester subjects.', 'pending')",
           [$petRef, $groupId]);
    $petId = (int)$pdo->lastInsertId();

    // Link in petition_group_members
    query("INSERT INTO petition_group_members (group_id, student_id, petition_id)
           VALUES (?, 1, ?)", [$groupId, $petId]);

    // Create demo document
    $docStorageKey = bin2hex(random_bytes(24)) . '.pdf';
    
    // Create dummy sample pdf in upload directory if directory exists
    $uploadDir = env('UPLOAD_DIR', 'C:/xampp/evsu_uploads');
    if (is_dir($uploadDir)) {
        file_put_contents($uploadDir . '/' . $docStorageKey, "%PDF-1.4 Sample Grade Card Document for Demo Review");
    }

    query("INSERT INTO petition_documents (petition_id, storage_key, original_filename, mime_type, file_size, sha256, status)
           VALUES (?, ?, 'Grade_Card_Semester_1.pdf', 'application/pdf', 2048, 'sample-sha256-hash', 'pending')",
           [$petId, $docStorageKey]);

    echo "Created sample petition group ({$groupRef}) with student petition and grade document for testing!" . PHP_EOL;
} else {
    echo "Sample petition group already exists (Group ID: {$existingGroup['group_id']})." . PHP_EOL;
}


