<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$target = $argv[1] ?? '';
if ($target === '' || $target !== db()->query('SELECT DATABASE()')->fetchColumn()) {
    fwrite(STDERR, "Pass the configured database name explicitly.\n");
    exit(1);
}
$pdo = db();
try {
    if ((int)query("SELECT GET_LOCK('evsu_paos_migration',10)")->fetchColumn() !== 1) {
        throw new RuntimeException('Another PAOS migration is running.');
    }
    $hasTable = static fn(string $table): bool => (bool)query(
        'SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',
        [$table]
    )->fetchColumn();
    if (!$hasTable('schema_versions')) throw new RuntimeException('The migration tracking table is missing.');
    $alreadyApplied = (bool)query('SELECT 1 FROM schema_versions WHERE version=17')->fetchColumn();

    if (!$hasTable('paos_documents')) {
        if ($alreadyApplied) throw new RuntimeException('Schema version 17 is recorded but the PAOS tables are missing. Inspect the database before retrying.');
        $sql = (string)file_get_contents(dirname(__DIR__) . '/assets/database/migrations/017_paos_document_registry.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (explode(';', $sql) as $statement) {
            if (trim($statement) !== '') $pdo->exec($statement);
        }
        echo "PAOS registry tables created.\n";
    } elseif (!$alreadyApplied) {
        echo "PAOS registry tables already exist; verifying and recording schema version 17.\n";
    }

    foreach ([
        'paos_documents' => ['paos_id','group_id','control_no','current_version','current_stage','pending_stage','status','last_error','closed_at','closed_by_user_id','closure_reason','finalized_at'],
        'paos_document_versions' => ['paos_version_id','paos_id','version_no','workflow_stage','approval_id','group_assessment_id','actor_user_id','actor_name','approved_at','data_snapshot','file_key','mime_type','file_size','sha256'],
    ] as $table => $columns) {
        if (!$hasTable($table)) throw new RuntimeException('Expected PAOS table is missing: ' . $table);
        $actual = query('SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=?', [$table])->fetchAll(PDO::FETCH_COLUMN);
        if ($missing = array_diff($columns, $actual)) throw new RuntimeException('PAOS table ' . $table . ' is missing columns: ' . implode(', ', $missing));
    }
    $indexes = query("SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name IN ('paos_documents','paos_document_versions')")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['uq_paos_group','uq_paos_control','uq_paos_version','uq_paos_stage','uq_paos_approval','uq_paos_assessment','uq_paos_file'] as $index) {
        if (!in_array($index, $indexes, true)) throw new RuntimeException('PAOS uniqueness constraint is missing: ' . $index);
    }
    query('INSERT IGNORE INTO schema_versions (version) VALUES (17)');
    echo "PAOS registry migration verified for {$target}.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'PAOS migration stopped: ' . $error->getMessage() . "\nDDL may have committed; inspect before retrying.\n");
    exit(1);
} finally {
    query("SELECT RELEASE_LOCK('evsu_paos_migration')");
}
