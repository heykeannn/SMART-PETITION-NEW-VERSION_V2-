<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Demo account inventory refused: CLI only.\n");
}

require_once dirname(__DIR__) . '/app/config.php';

$deactivate = in_array('--deactivate', $argv, true);
$confirmed = in_array('--confirm', $argv, true);

if ($deactivate && !$confirmed) {
    fwrite(STDERR, "No accounts changed: --deactivate also requires --confirm.\n");
    exit(1);
}

$accounts = query("SELECT user_id, role, email, is_active
                   FROM users
                   WHERE email LIKE '%@example.test'
                   ORDER BY user_id")->fetchAll();

if (!$accounts) {
    echo "No @example.test demo accounts found." . PHP_EOL;
    exit;
}

echo "ID\tROLE\tEMAIL\tACTIVE" . PHP_EOL;
foreach ($accounts as $account) {
    echo implode("\t", [
        (string)$account['user_id'],
        $account['role'],
        $account['email'],
        (int)$account['is_active'] === 1 ? 'yes' : 'no',
    ]) . PHP_EOL;
}

if (!$deactivate) {
    echo count($accounts) . " demo account(s) listed; no changes made." . PHP_EOL;
    exit;
}

$pdo = db();
$pdo->beginTransaction();
try {
    $statement = $pdo->prepare("UPDATE users
                                SET is_active=0, auth_version=auth_version+1
                                WHERE email LIKE '%@example.test' AND is_active=1");
    $statement->execute();
    $changed = $statement->rowCount();
    $pdo->commit();
    echo "Deactivated {$changed} demo account(s); no users were deleted." . PHP_EOL;
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Demo account deactivation failed; no users were deleted.\n");
    exit(1);
}
