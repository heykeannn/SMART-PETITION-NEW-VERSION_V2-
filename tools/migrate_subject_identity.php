<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$target = $argv[1] ?? '';
if (!preg_match('/^evsu_test_phase_5_2_3_[0-9]{8}_[0-9]{6}$/D', $target)) {
    fwrite(STDERR, "Migration 021 is restricted to a uniquely named Phase 5.2.3 isolated database.\n"); exit(1);
}
$pdo = db();
$currentDatabase = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if ($currentDatabase !== $target) { fwrite(STDERR, "Target mismatch: configured database is '{$currentDatabase}', requested '{$target}'.\n"); exit(1); }

function identity_table_exists(string $table): bool {
    return (bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$table])->fetchColumn();
}
function identity_column(string $table, string $column): ?array {
    return query('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$table,$column])->fetch() ?: null;
}
function identity_index(string $table, string $name): ?array {
    return query('SELECT index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=? GROUP BY index_name,non_unique', [$table,$name])->fetch() ?: null;
}
function identity_fk(string $table, string $name): ?array {
    return query("SELECT kcu.constraint_name,kcu.column_name,kcu.referenced_table_name,kcu.referenced_column_name,rc.delete_rule FROM information_schema.key_column_usage kcu JOIN information_schema.referential_constraints rc ON rc.constraint_schema=kcu.constraint_schema AND rc.constraint_name=kcu.constraint_name AND rc.table_name=kcu.table_name WHERE kcu.constraint_schema=DATABASE() AND kcu.table_name=? AND kcu.constraint_name=?", [$table,$name])->fetch() ?: null;
}
function validate_identity_schema(): void {
    $columns = [
        ['curriculum_subject_definitions','curriculum_id','int(11)'],
        ['curriculum_subject_definitions','curriculum_subject_id','int(11)'],
        ['curriculum_subject_definitions','subject_code','varchar(30)'],
        ['curriculum_subject_definitions','subject_title','varchar(150)'],
        ['curriculum_subject_definitions','academic_units','decimal(4,1)'],
        ['curriculum_subject_definitions','lecture_hours','decimal(4,1)'],
        ['curriculum_subject_definitions','laboratory_hours','decimal(4,1)'],
        ['curriculum_subject_definitions','source_reference','varchar(255)'],
        ['petition_groups','curriculum_subject_id','int(11)'],
        ['petitions','curriculum_subject_id','int(11)'],
    ];
    foreach ($columns as [$table,$column,$type]) {
        $actual = identity_column($table,$column);
        if (!$actual || strtolower((string)$actual['COLUMN_TYPE']) !== $type) throw new RuntimeException("Column definition mismatch or missing: {$table}.{$column}");
    }
    $checks = [
        ['curriculum_subject_definitions','uq_curriculum_subject_definition_mapping','curriculum_subject_id'],
        ['curriculum_subject_definitions','uq_curriculum_subject_definition_code','curriculum_id,subject_code'],
        ['petition_groups','idx_petition_groups_curriculum_subject','curriculum_subject_id,semester_id'],
        ['petition_groups','uq_petition_group_curriculum_subject_semester','curriculum_subject_id,semester_id'],
        ['petitions','idx_petitions_curriculum_subject','curriculum_subject_id'],
    ];
    foreach ($checks as [$table,$name,$columns]) {
        $actual = identity_index($table,$name);
        if (!$actual || $actual['columns'] !== $columns) throw new RuntimeException("Index {$name} is missing or unexpected.");
    }
    $foreignKeys = [
        ['curriculum_subject_definitions','fk_curriculum_subject_definition_curriculum','curriculums','curriculum_id'],
        ['curriculum_subject_definitions','fk_curriculum_subject_definition_mapping','curriculum_subjects','curriculum_subject_id'],
        ['petition_groups','fk_petition_groups_curriculum_subject','curriculum_subjects','curriculum_subject_id'],
        ['petitions','fk_petitions_curriculum_subject','curriculum_subjects','curriculum_subject_id'],
    ];
    foreach ($foreignKeys as [$table,$name,$refTable,$refColumn]) {
        $actual = identity_fk($table,$name);
        if (!$actual || $actual['referenced_table_name'] !== $refTable || $actual['referenced_column_name'] !== $refColumn || strtoupper((string)$actual['delete_rule']) !== 'RESTRICT') throw new RuntimeException("Foreign key {$name} is missing or invalid.");
    }
}

$lockAcquired = false; $lock = 'evsu_subject_identity_migration';
try {
    foreach (['schema_versions','curriculums','curriculum_subjects','subjects','petition_groups','petitions'] as $table) if (!identity_table_exists($table)) throw new RuntimeException("Migration dependency table is missing: {$table}");
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=20')->fetchColumn()) throw new RuntimeException('Migration 020 is not recorded; refusing to apply migration 021.');
    if ((int)query("SELECT GET_LOCK('{$lock}',10)")->fetchColumn() !== 1) throw new RuntimeException('Another subject identity migration is running.');
    $lockAcquired = true;
    $version21 = (bool)query('SELECT 1 FROM schema_versions WHERE version=21')->fetchColumn();
    if ($version21) {
        try { validate_identity_schema(); }
        catch (Throwable $e) { throw new RuntimeException('Schema version 21 is recorded but the subject identity migration is incomplete; refusing to continue or re-record it.'); }
        echo "Migration 021 applied and fully validated for {$target}.\n";
        return;
    }
    if (!identity_table_exists('curriculum_subject_definitions')) {
        $pdo->exec("CREATE TABLE curriculum_subject_definitions (
            definition_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            curriculum_id INT NOT NULL,
            curriculum_subject_id INT NOT NULL,
            subject_code VARCHAR(30) NOT NULL,
            subject_title VARCHAR(150) NOT NULL,
            academic_units DECIMAL(4,1) NOT NULL,
            lecture_hours DECIMAL(4,1) NULL,
            laboratory_hours DECIMAL(4,1) NULL,
            source_reference VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_curriculum_subject_definition_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
            CONSTRAINT fk_curriculum_subject_definition_mapping FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
            UNIQUE KEY uq_curriculum_subject_definition_mapping (curriculum_subject_id),
            UNIQUE KEY uq_curriculum_subject_definition_code (curriculum_id, subject_code),
            KEY idx_curriculum_subject_definition_identity (curriculum_id, subject_code, subject_title)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    if (!identity_index('curriculum_subject_definitions','uq_curriculum_subject_definition_mapping')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD UNIQUE KEY uq_curriculum_subject_definition_mapping (curriculum_subject_id)');
    if (!identity_index('curriculum_subject_definitions','uq_curriculum_subject_definition_code')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD UNIQUE KEY uq_curriculum_subject_definition_code (curriculum_id, subject_code)');
    if (!identity_index('curriculum_subject_definitions','idx_curriculum_subject_definition_identity')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD KEY idx_curriculum_subject_definition_identity (curriculum_id, subject_code, subject_title)');
    if (!identity_fk('curriculum_subject_definitions','fk_curriculum_subject_definition_curriculum')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD CONSTRAINT fk_curriculum_subject_definition_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT');
    if (!identity_fk('curriculum_subject_definitions','fk_curriculum_subject_definition_mapping')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD CONSTRAINT fk_curriculum_subject_definition_mapping FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT');
    if (!identity_column('petition_groups','curriculum_subject_id')) $pdo->exec('ALTER TABLE petition_groups ADD COLUMN curriculum_subject_id INT NULL');
    if (!identity_index('petition_groups','idx_petition_groups_curriculum_subject')) $pdo->exec('ALTER TABLE petition_groups ADD KEY idx_petition_groups_curriculum_subject (curriculum_subject_id, semester_id)');
    if (!identity_index('petition_groups','idx_petition_groups_subject_semester')) $pdo->exec('ALTER TABLE petition_groups ADD KEY idx_petition_groups_subject_semester (subject_id, semester_id)');
    $legacyGroupUnique = identity_index('petition_groups','subject_id');
    if ($legacyGroupUnique && (int)$legacyGroupUnique['non_unique'] === 0 && $legacyGroupUnique['columns'] === 'subject_id,semester_id') $pdo->exec('ALTER TABLE petition_groups DROP INDEX subject_id');
    if (!identity_index('petition_groups','uq_petition_group_curriculum_subject_semester')) $pdo->exec('ALTER TABLE petition_groups ADD UNIQUE KEY uq_petition_group_curriculum_subject_semester (curriculum_subject_id, semester_id)');
    if (!identity_fk('petition_groups','fk_petition_groups_curriculum_subject')) $pdo->exec('ALTER TABLE petition_groups ADD CONSTRAINT fk_petition_groups_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT');
    if (!identity_column('petitions','curriculum_subject_id')) $pdo->exec('ALTER TABLE petitions ADD COLUMN curriculum_subject_id INT NULL');
    if (!identity_index('petitions','idx_petitions_curriculum_subject')) $pdo->exec('ALTER TABLE petitions ADD KEY idx_petitions_curriculum_subject (curriculum_subject_id)');
    if (!identity_fk('petitions','fk_petitions_curriculum_subject')) $pdo->exec('ALTER TABLE petitions ADD CONSTRAINT fk_petitions_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT');
    validate_identity_schema();
    query('INSERT IGNORE INTO schema_versions (version) VALUES (21)');
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=21')->fetchColumn()) throw new RuntimeException('Schema version 21 was not recorded after validation.');
    echo "Migration 021 applied and fully validated for {$target}.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration 021 stopped safely: ' . $error->getMessage() . "\n");
    fwrite(STDERR, "MariaDB DDL implicitly commits; inspect the isolated schema before retrying.\n"); exit(1);
} finally { if ($lockAcquired) query("SELECT RELEASE_LOCK('{$lock}')"); }
