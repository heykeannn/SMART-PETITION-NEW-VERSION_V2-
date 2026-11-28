<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$target = $argv[1] ?? '';
if (!preg_match('/^evsu_test_phase_5_2_2_[0-9]{8}_[0-9]{6}$/D', $target)) {
    fwrite(STDERR, "Migration 020 is restricted to a uniquely named Phase 5.2.2 isolated database.\n"); exit(1);
}
$pdo = db();
$currentDatabase = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if ($currentDatabase !== $target) { fwrite(STDERR, "Target mismatch: configured database is '{$currentDatabase}', requested '{$target}'.\n"); exit(1); }

$definitions = [
    'prerequisite_verification_status' => ['type'=>"enum('UNVERIFIED','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES')", 'sql'=>"ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_verification_status ENUM('UNVERIFIED','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES') NOT NULL DEFAULT 'UNVERIFIED'"],
    'prerequisite_verified_by' => ['type'=>'int(11)', 'sql'=>'ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_verified_by INT NULL'],
    'prerequisite_verified_at' => ['type'=>'datetime', 'sql'=>'ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_verified_at DATETIME NULL'],
    'prerequisite_source_reference' => ['type'=>'varchar(255)', 'sql'=>'ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_source_reference VARCHAR(255) NULL'],
];
function migration_column(string $name): ?array { return query('SELECT COLUMN_NAME,COLUMN_TYPE,COLUMN_DEFAULT,IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', ['curriculum_subjects',$name])->fetch() ?: null; }
function migration_index(string $name): ?array { return query('SELECT index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=? GROUP BY index_name,non_unique', ['curriculum_subjects',$name])->fetch() ?: null; }
function migration_foreign_key(): ?array { return query("SELECT kcu.constraint_name,kcu.column_name,kcu.referenced_table_name,kcu.referenced_column_name,rc.delete_rule FROM information_schema.key_column_usage kcu JOIN information_schema.referential_constraints rc ON rc.constraint_schema=kcu.constraint_schema AND rc.constraint_name=kcu.constraint_name AND rc.table_name=kcu.table_name WHERE kcu.constraint_schema=DATABASE() AND kcu.table_name='curriculum_subjects' AND kcu.constraint_name='fk_curriculum_subject_prereq_verified_by'")->fetch() ?: null; }
function validate_migration_schema(array $definitions): void {
    foreach ($definitions as $name => $definition) {
        $column = migration_column($name);
        if (!$column || strtolower((string)$column['COLUMN_TYPE']) !== strtolower($definition['type'])) throw new RuntimeException("Column definition mismatch or missing: {$name}");
        if ($name === 'prerequisite_verification_status' && ($column['IS_NULLABLE'] !== 'NO' || trim((string)$column['COLUMN_DEFAULT'], "'") !== 'UNVERIFIED')) throw new RuntimeException('Verification status nullability/default is invalid.');
    }
    $index = migration_index('idx_curriculum_subject_prereq_verification');
    if (!$index || $index['columns'] !== 'curriculum_id,prerequisite_verification_status') throw new RuntimeException('Verification index is missing or has unexpected columns.');
    $foreignKey = migration_foreign_key();
    if (!$foreignKey || $foreignKey['column_name'] !== 'prerequisite_verified_by' || $foreignKey['referenced_table_name'] !== 'employees' || $foreignKey['referenced_column_name'] !== 'employee_id' || strtoupper((string)$foreignKey['delete_rule']) !== 'RESTRICT') throw new RuntimeException('Verification actor foreign key is missing or invalid.');
}

$lockAcquired = false; $lock = 'evsu_academic_verification_migration';
try {
    foreach (['schema_versions','curriculum_subjects','employees'] as $table) if (!(bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$table])->fetchColumn()) throw new RuntimeException("Migration dependency table is missing: {$table}");
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=19')->fetchColumn()) throw new RuntimeException('Migration 019 is not recorded; refusing to apply migration 020.');
    if ((int)query("SELECT GET_LOCK('{$lock}',10)")->fetchColumn() !== 1) throw new RuntimeException('Another academic verification migration is running.');
    $lockAcquired = true;
    $version20 = (bool)query('SELECT 1 FROM schema_versions WHERE version=20')->fetchColumn();
    $presentCount = 0; foreach (array_keys($definitions) as $name) if (migration_column($name)) $presentCount++;
    if ($version20 && ($presentCount !== count($definitions) || !migration_index('idx_curriculum_subject_prereq_verification') || !migration_foreign_key())) throw new RuntimeException('Schema version 20 is recorded but the migration is incomplete; refusing to re-record it.');
    foreach ($definitions as $name=>$definition) {
        $existing = migration_column($name);
        if ($existing) { if (strtolower((string)$existing['COLUMN_TYPE']) !== strtolower($definition['type'])) throw new RuntimeException("Existing column {$name} has an incompatible type."); continue; }
        $pdo->exec($definition['sql']);
        if (!migration_column($name)) throw new RuntimeException("DDL completed without creating {$name}.");
    }
    $index = migration_index('idx_curriculum_subject_prereq_verification');
    if ($index && $index['columns'] !== 'curriculum_id,prerequisite_verification_status') throw new RuntimeException('Existing verification index has incompatible columns.');
    if (!$index) { $pdo->exec('ALTER TABLE curriculum_subjects ADD KEY idx_curriculum_subject_prereq_verification (curriculum_id, prerequisite_verification_status)'); }
    if (!migration_foreign_key()) { $pdo->exec('ALTER TABLE curriculum_subjects ADD CONSTRAINT fk_curriculum_subject_prereq_verified_by FOREIGN KEY (prerequisite_verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT'); }
    validate_migration_schema($definitions);
    query('INSERT IGNORE INTO schema_versions (version) VALUES (20)');
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=20')->fetchColumn()) throw new RuntimeException('Schema version 20 was not recorded after validation.');
    echo "Migration 020 applied and fully validated for {$target}.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration 020 stopped safely: ' . $error->getMessage() . "\n");
    fwrite(STDERR, "MariaDB DDL implicitly commits; inspect the isolated schema before retrying.\n"); exit(1);
} finally { if ($lockAcquired) query("SELECT RELEASE_LOCK('{$lock}')"); }
