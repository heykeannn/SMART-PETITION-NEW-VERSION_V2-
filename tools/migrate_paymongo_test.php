<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__).'/app/config.php';

function migration_stop(string $message, int $code = 1): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit($code);
}

$target = env('PAYMONGO_TEST_DATABASE');
if (env('APP_ENV') !== 'test' || ! preg_match('/^evsu_paymongo_test_[a-f0-9]{10}$/D', $target)
    || ! hash_equals($target, env('DB_DATABASE')) || hash_equals($target, 'evsu_petition_system')
    || hash_equals($target, 'evsu_phase9_3_demo_a73a36f127')) {
    migration_stop('Migration refused: APP_ENV, DB_DATABASE, and PAYMONGO_TEST_DATABASE must identify the same exact disposable target.');
}
$username = env('MIGRATE_DB_USERNAME');
if ($username === '') {
    migration_stop('Migration refused: configure a dedicated DDL account scoped only to PAYMONGO_TEST_DATABASE.');
}
$runtimeUser = env('DB_USERNAME');
if ($runtimeUser === '' || hash_equals($username, $runtimeUser)) {
    migration_stop('Migration refused: configure separate DML-only runtime and DDL migration accounts.');
}

try {
    $pdo = new PDO('mysql:host='.env('DB_HOST', '127.0.0.1').';port='.env('DB_PORT', '3306').';dbname='.$target.';charset=utf8mb4',
        $username, env('MIGRATE_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if (! hash_equals($target, (string) $pdo->query('SELECT DATABASE()')->fetchColumn())) {
        migration_stop('Migration refused: connected schema does not match the exact allowlisted target.');
    }
    $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
    $targetGrant = false;
    foreach ($grants as $grant) {
        $grant = strtolower((string) $grant);
        if (str_contains($grant, 'evsu_petition_system') || str_contains($grant, 'evsu_phase9_3_demo_a73a36f127')) {
            migration_stop('Migration refused: migration identity has a protected database grant.');
        }
        if (preg_match('/\\bon\\s+`?\\*`?\\.\\*/', $grant) && ! str_contains($grant, 'usage')) {
            migration_stop('Migration refused: migration identity has global privileges.');
        }
        if (str_contains($grant, strtolower($target))) {
            $targetGrant = true;
        } elseif (! str_contains($grant, 'usage')) {
            migration_stop('Migration refused: migration identity has a grant outside the exact target schema.');
        }
    }
    if (! $targetGrant) {
        migration_stop('Migration refused: migration identity has no grant on the exact target schema.');
    }
    $runtime = new PDO('mysql:host='.env('DB_HOST', '127.0.0.1').';port='.env('DB_PORT', '3306').';dbname='.$target.';charset=utf8mb4',
        $runtimeUser, env('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if (! hash_equals($target, (string) $runtime->query('SELECT DATABASE()')->fetchColumn())) {
        migration_stop('Migration refused: runtime identity selected an unexpected database.');
    }
    $runtimeTargetGrant = false;
    foreach ($runtime->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        $grant = strtolower((string) $grant);
        if (str_contains($grant, 'evsu_petition_system') || str_contains($grant, 'evsu_phase9_3_demo_a73a36f127')) {
            migration_stop('Migration refused: runtime identity has a protected database grant.');
        }
        if (preg_match('/\\bon\\s+`?\\*`?\\.\\*/', $grant) && ! str_contains($grant, 'usage')) {
            migration_stop('Migration refused: runtime identity has global privileges.');
        }
        if (str_contains($grant, strtolower($target))) {
            if (! preg_match('/^grant\\s+(select|insert|update|delete|execute)(?:\\s*,\\s*(?:select|insert|update|delete|execute))*\\s+on\\s+/i', trim($grant)) || preg_match('/\\bwith\\s+grant\\s+option\\b/i', $grant)) {
                migration_stop('Migration refused: runtime identity is not DML-only.');
            }
            $runtimeTargetGrant = true;
        } elseif (! str_contains($grant, 'usage')) {
            migration_stop('Migration refused: runtime identity has a grant outside the exact target schema.');
        }
    }
    if (! $runtimeTargetGrant) {
        migration_stop('Migration refused: runtime identity has no scoped grant on the exact target schema.');
    }
    $marker = (int) $pdo->query('SELECT COUNT(*) FROM schema_versions WHERE version=42')->fetchColumn();
    if ($marker !== 1) {
        migration_stop('Migration refused: target must be the clean current-schema baseline at marker 42.');
    }
    $unexpected = (int) $pdo->query('SELECT COUNT(*) FROM schema_versions WHERE version IN (43,44,46)')->fetchColumn();
    if ($unexpected !== 0) {
        migration_stop('Migration refused: one or more GPC/PayMongo migration markers already exist. Inspect the target manually.');
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM schema_versions WHERE version=45')->fetchColumn() !== 0) {
        migration_stop('Migration refused: marker 45 belongs to the separately guarded mock-executive flow and must be reviewed independently.');
    }
    $objectNames = ['group_payment_certification_sequences', 'group_payment_certifications', 'group_payment_certification_members', 'group_payment_certification_events', 'paymongo_checkout_sessions', 'paymongo_webhook_events', 'payment_confirmations'];
    $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=? AND table_name IN ('.implode(',', array_fill(0, count($objectNames), '?')).')');
    $check->execute([$target, ...$objectNames]);
    if ((int) $check->fetchColumn() !== 0) {
        migration_stop('Migration refused: target contains objects from an incomplete or conflicting migration.');
    }

    $migrationDir = dirname(__DIR__).'/assets/database/migrations/';
    // Migration 045 is intentionally not included. Its only existing runner and
    // authorization are pinned to the historical demo identity, not this target.
    foreach (['043_group_payment_certification.sql', '044_gpc_immutable_documents.sql', '046_paymongo_test_checkout.sql'] as $file) {
        $path = $migrationDir.$file;
        if (! is_file($path)) {
            migration_stop('Migration file is missing: '.$file);
        }
        $sql = (string) file_get_contents($path);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            if (preg_match('/\b(USE|CREATE\s+DATABASE|DROP\s+DATABASE)\b/i', $statement)) {
                migration_stop('Migration stopped: forbidden database-selection or database-drop statement found in '.$file);
            }
            $pdo->exec($statement);
        }
        $version = (int) substr($file, 0, 3);
        if (! (bool) $pdo->query('SELECT 1 FROM schema_versions WHERE version='.$version)->fetchColumn()) {
            migration_stop('Migration stopped: marker verification failed after '.$file.'; inspect committed DDL before retrying.');
        }
        echo 'PASS: '.$file.' installed and marker '.$version.' verified.'.PHP_EOL;
    }
    foreach (['paymongo_checkout_sessions', 'paymongo_webhook_events', 'payment_confirmations', 'group_payment_certifications'] as $table) {
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=?');
        $stmt->execute([$target, $table]);
        if (! $stmt->fetchColumn()) {
            migration_stop('Migration verification failed: required table '.$table.' is absent.');
        }
    }
    echo 'PASS: isolated payment schema migrations 043, 044, and 046 complete; guarded migration 045 was not run.'.PHP_EOL;
} catch (Throwable $error) {
    migration_stop('Migration failed; no institutional schema was selected. MariaDB DDL may commit independently, so inspect the isolated target before retrying. Error class: '.get_class($error));
}
