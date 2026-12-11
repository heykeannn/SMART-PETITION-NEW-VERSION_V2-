<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__).'/app/config.php';

const MOCK_045_DATABASE = 'evsu_phase9_3_demo_a73a36f127';
const MOCK_045_USER = 'maya_demo_a73a36f127';
const MOCK_045_BACKUP = '/home/kean/.local/share/evsu/payment_phase_9_3/mock_approval_reconciliation_20261208/pre_migration_demo.sql';
const MOCK_045_BACKUP_SHA256 = 'f9c9c1d0987cf71f81813340b309185eb7866463dcf4f52a5c72537e76002c07';

function mock_045_require_isolation(PDO $pdo): void
{
    if (env('APP_ENV') !== 'test' || env('DB_HOST') !== '127.0.0.1' || env('DB_PORT') !== '3306'
        || env('DB_DATABASE') !== MOCK_045_DATABASE || env('DB_USERNAME') !== MOCK_045_USER
        || env('EVSU_MOCK_EXECUTIVE_APPROVAL_ENABLED') !== '1'
        || env('GPC_ACCOUNTING_APPROVAL_REQUIRED') !== '1'
        || (string) $pdo->query('SELECT DATABASE()')->fetchColumn() !== MOCK_045_DATABASE
        || (string) $pdo->query("SELECT SUBSTRING_INDEX(CURRENT_USER(),'@',1)")->fetchColumn() !== MOCK_045_USER) {
        throw new RuntimeException('Refused: this migration is limited to the verified synthetic demonstration database.');
    }
    foreach ($pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        if (str_contains((string) $grant, '`evsu_petition_system`')
            || (str_contains((string) $grant, 'ON *.*') && ! str_contains((string) $grant, 'GRANT USAGE ON *.*'))) {
            throw new RuntimeException('Refused: runtime database account has non-demo privileges.');
        }
    }
    try {
        $pdo->query('SELECT 1 FROM evsu_petition_system.users LIMIT 1');
        throw new RuntimeException('Refused: runtime account can read the institutional database.');
    } catch (PDOException $error) {
        if (! in_array((int) ($error->errorInfo[1] ?? 0), [1044, 1142], true)) {
            throw new RuntimeException('Refused: institutional database denial could not be verified.', 0, $error);
        }
    }
    if (! is_file(MOCK_045_BACKUP) || (fileperms(MOCK_045_BACKUP) & 0o077) !== 0
        || ! hash_equals(MOCK_045_BACKUP_SHA256, (string) hash_file('sha256', MOCK_045_BACKUP))) {
        throw new RuntimeException('Refused: the verified private backup is missing or changed.');
    }
}

function mock_045_schema_complete(PDO $pdo): bool
{
    $column = $pdo->prepare('SELECT COLUMN_TYPE,IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
    $column->execute(['petition_approvals', 'decision_source']);
    $source = $column->fetch();
    $column->execute(['petition_approvals', 'actor_label']);
    $label = $column->fetch();
    $column->execute(['paos_document_versions', 'actor_user_id']);
    $paosActor = $column->fetch();
    $column->execute(['petition_approvals', 'approver_id']);
    $approver = $column->fetch();
    if (! $source || ! str_contains((string) $source['COLUMN_TYPE'], "'mock_test'") || ! $label
        || ! $paosActor || $paosActor['IS_NULLABLE'] !== 'YES' || ! $approver || $approver['IS_NULLABLE'] !== 'YES') {
        return false;
    }
    $constraints = $pdo->query("SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.check_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ('chk_petition_approval_provenance','chk_mock_exec_stage','chk_mock_exec_evidence')")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($constraints) !== 3 || ! str_contains((string) $constraints['chk_mock_exec_stage'], '3,4,5')
        || ! str_contains((string) $constraints['chk_petition_approval_provenance'], 'mock_test')) {
        return false;
    }
    $table = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='mock_executive_approval_runs'")->fetchColumn();
    if ((int) $table !== 1) {
        return false;
    }
    $indexes = $pdo->query("SELECT DISTINCT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='mock_executive_approval_runs'")->fetchAll(PDO::FETCH_COLUMN);
    $foreignKeys = $pdo->query("SELECT DISTINCT CONSTRAINT_NAME FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name='mock_executive_approval_runs'")->fetchAll(PDO::FETCH_COLUMN);

    return ! array_diff(['PRIMARY', 'uq_mock_exec_group_stage', 'uq_mock_exec_trigger_stage', 'idx_mock_exec_state'], $indexes)
        && ! array_diff(['fk_mock_exec_group', 'fk_mock_exec_trigger'], $foreignKeys);
}

try {
    if (! in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
        throw new RuntimeException('Usage: php tools/migrate_045_mock_approval.php --check|--apply');
    }
    $pdo = db();
    mock_045_require_isolation($pdo);
    if ((int) $pdo->query("SELECT GET_LOCK('evsu_mock_045_schema',0)")->fetchColumn() !== 1) {
        throw new RuntimeException('Another mock schema migration is running.');
    }
    try {
        $marker = (int) $pdo->query('SELECT COUNT(*) FROM schema_versions WHERE version=45')->fetchColumn();
        if ($marker && ! mock_045_schema_complete($pdo)) {
            throw new RuntimeException('Version 45 marker exists without complete matching objects.');
        }
        if (($argv[1] ?? '') === '--check') {
            echo $marker ? "Version 45 complete.\n" : "Isolated target and private backup verified; version 45 not installed.\n";
        } elseif (! $marker) {
            $before = [];
            foreach (['users', 'students', 'petition_approvals', 'payments', 'group_payment_certifications', 'paos_document_versions'] as $table) {
                $before[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
            }
            $sql = (string) file_get_contents(dirname(__DIR__).'/assets/database/migrations/045_isolated_mock_executive_approvals.sql');
            $sql = preg_replace('/^--.*$/m', '', $sql);
            foreach (explode(';', $sql) as $statement) {
                if (trim($statement) !== '') {
                    $pdo->exec($statement);
                }
            }
            if (! mock_045_schema_complete($pdo)) {
                throw new RuntimeException('Schema 45 is incomplete; marker was not inserted. Inspect committed DDL before retrying.');
            }
            foreach ($before as $table => $count) {
                if ($count !== (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn()) {
                    throw new RuntimeException('Existing row count changed; marker was not inserted.');
                }
            }
            $pdo->exec('INSERT INTO schema_versions (version) VALUES (45)');
            echo "Version 45 installed and verified on isolated synthetic database.\n";
        } else {
            echo "Version 45 already installed and verified.\n";
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('evsu_mock_045_schema')");
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration stopped: '.$error->getMessage()."\n");
    exit(1);
}
