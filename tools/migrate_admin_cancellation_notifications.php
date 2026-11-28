<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/database_schema.php';

$pdo = db();
$lockName = 'evsu_migration_012_admin_cancellation_notifications';
$lockAcquired = (int)$pdo->query("SELECT GET_LOCK('{$lockName}', 10)")->fetchColumn();
if ($lockAcquired !== 1) {
    fwrite(STDERR, "Migration stopped: another migration process holds the lock.\n");
    exit(1);
}

$status = 0;
try {
    if (query('SELECT 1 FROM schema_versions WHERE version=12')->fetchColumn()) {
        echo "Migration 012 is already installed.\n";
    } else {
        $migrationFile = dirname(__DIR__) . '/assets/database/migrations/012_admin_cancellation_notifications.sql';
        $baselineFile = dirname(__DIR__) . '/assets/database/schema/current_schema.sql';
        if (!is_file($migrationFile) || !is_file($baselineFile)) throw new RuntimeException('Migration definition files are missing.');
        $migrationSql = (string)file_get_contents($migrationFile);
        $baselineSql = (string)file_get_contents($baselineFile);
        $expectedEnum = "ENUM('department_head','accounting','campus_director','vpaa','university_president')";
        foreach ([$migrationSql, $baselineSql] as $definition) {
            if (!str_contains($definition, $expectedEnum)
                || !str_contains($definition, 'petition_administrative_actions')
                || !str_contains($definition, 'notifications')
                || !str_contains($definition, 'group_id, action_type')
                || !str_contains($definition, 'user_id, event_key')) {
                throw new RuntimeException('Migration and baseline schema definitions are inconsistent.');
            }
        }
        if (!str_contains($migrationSql, 'audit_logs ADD COLUMN IF NOT EXISTS details')
            || !str_contains($baselineSql, 'details TEXT NULL')) {
            throw new RuntimeException('Audit details column definition is inconsistent.');
        }

        foreach (['users','employees','petition_groups','petitions','petition_approvals','audit_logs','schema_versions'] as $table) {
            $exists = (int)query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])->fetchColumn();
            if ($exists !== 1) throw new RuntimeException('Baseline table is missing: ' . $table);
        }
        $approvalColumns = $pdo->query('SHOW COLUMNS FROM petition_approvals')->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff(['approval_id','group_id','sequence_no','approval_role','status'], $approvalColumns)) {
            throw new RuntimeException('Baseline approval table is incompatible.');
        }

        $workflowRoles = APPROVAL_ROLES;
        $placeholders = implode(',', array_fill(0, count($workflowRoles), '?'));
        $conflicts = query("SELECT approval_id,group_id,sequence_no,approval_role,status
            FROM petition_approvals
            WHERE approval_role NOT IN ({$placeholders}) OR sequence_no > ?
            LIMIT 20", array_merge($workflowRoles, [count($workflowRoles)]))->fetchAll();
        if ($conflicts) {
            fwrite(STDERR, "Migration stopped: invalid approval roles or workflow stages require manual review.\n");
            foreach ($conflicts as $row) fwrite(STDERR, json_encode($row) . PHP_EOL);
            $status = 1;
        } else {
            $sql = preg_replace('/^--.*$/m', '', $migrationSql);
            $pdo->exec((string)$sql);
            validate_database_schema($pdo);
            echo "Migration 012 installed.\n";
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration 012 failed: ' . $error->getMessage() . PHP_EOL);
    $status = 1;
} finally {
    $pdo->query("SELECT RELEASE_LOCK('{$lockName}')");
}
exit($status);
