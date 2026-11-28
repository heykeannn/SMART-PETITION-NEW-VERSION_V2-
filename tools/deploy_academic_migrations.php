<?php
declare(strict_types=1);

/**
 * Explicitly controlled production deployment runner for migrations 020 and 021.
 *
 * This is intentionally separate from the isolated-database runners. It refuses
 * to do anything unless the exact production target, a fresh verified backup,
 * an explicit command-line authorization, and a maintenance-window flag are all
 * present. It is prepared for a later authorized deployment; it is not invoked
 * by application requests.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$options = getopt('', ['target:', 'backup:', 'authorize-production', 'maintenance-window']);
$target = (string)($options['target'] ?? '');
$backup = (string)($options['backup'] ?? '');
$authorized = array_key_exists('authorize-production', $options)
    && getenv('EVSU_PRODUCTION_MIGRATION_AUTHORIZATION') === 'I_UNDERSTAND_ACTIVE_DATABASE_MIGRATION';
$maintenanceWindow = array_key_exists('maintenance-window', $options)
    && getenv('EVSU_MAINTENANCE_WINDOW_CONFIRMED') === '1';

function production_fail(string $message): never {
    fwrite(STDERR, "Production migration refused: {$message}\n");
    exit(1);
}

if ($target !== 'evsu_petition_system') production_fail('the target must be exactly evsu_petition_system.');
if (!$authorized) production_fail('provide --authorize-production and the EVSU_PRODUCTION_MIGRATION_AUTHORIZATION environment flag.');
if (!$maintenanceWindow) production_fail('provide --maintenance-window and EVSU_MAINTENANCE_WINDOW_CONFIRMED=1.');
if ($backup === '' || !is_file($backup) || !is_readable($backup)) production_fail('a readable --backup file is required.');
$backupRealPath = realpath($backup);
if ($backupRealPath === false || !str_starts_with(strtolower(str_replace('\\', '/', $backupRealPath)), 'c:/xampp/evsu_backups/')) production_fail('the backup must be under C:/xampp/evsu_backups.');
if ((int)filesize($backupRealPath) <= 0) production_fail('the backup file is empty.');
if (filemtime($backupRealPath) === false || filemtime($backupRealPath) < time() - 86400) production_fail('the backup must have been created within the last 24 hours.');
$backupText = file_get_contents($backupRealPath);
if ($backupText === false || preg_match('/^\s*(CREATE\s+DATABASE|USE)\b/im', $backupText)) production_fail('the backup contains executable database-selection statements.');

$pdo = db();
$currentDatabase = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if ($currentDatabase !== $target) production_fail("configured database is '{$currentDatabase}', not the requested production target.");

function production_table_exists(string $table): bool { return (bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$table])->fetchColumn(); }
function production_column(string $table, string $column): ?array { return query('SELECT COLUMN_NAME,COLUMN_TYPE,COLUMN_DEFAULT,IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$table, $column])->fetch() ?: null; }
function production_index(string $table, string $name): ?array { return query('SELECT index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=? GROUP BY index_name,non_unique', [$table, $name])->fetch() ?: null; }
function production_fk(string $table, string $name): ?array { return query("SELECT kcu.constraint_name,kcu.column_name,kcu.referenced_table_name,kcu.referenced_column_name,rc.delete_rule FROM information_schema.key_column_usage kcu JOIN information_schema.referential_constraints rc ON rc.constraint_schema=kcu.constraint_schema AND rc.constraint_name=kcu.constraint_name AND rc.table_name=kcu.table_name WHERE kcu.constraint_schema=DATABASE() AND kcu.table_name=? AND kcu.constraint_name=?", [$table, $name])->fetch() ?: null; }
function validate_production_020(): void {
    $expected = [
        'prerequisite_verification_status' => "enum('UNVERIFIED','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES')",
        'prerequisite_verified_by' => 'int(11)',
        'prerequisite_verified_at' => 'datetime',
        'prerequisite_source_reference' => 'varchar(255)',
    ];
    foreach ($expected as $name => $type) {
        $column = production_column('curriculum_subjects', $name);
        if (!$column || strtolower((string)$column['COLUMN_TYPE']) !== strtolower($type)) throw new RuntimeException("Migration 020 column invalid: {$name}");
    }
    $status = production_column('curriculum_subjects', 'prerequisite_verification_status');
    if ($status['IS_NULLABLE'] !== 'NO' || trim((string)$status['COLUMN_DEFAULT'], "'") !== 'UNVERIFIED') throw new RuntimeException('Migration 020 status default/nullability is invalid.');
    $index = production_index('curriculum_subjects', 'idx_curriculum_subject_prereq_verification');
    if (!$index || $index['columns'] !== 'curriculum_id,prerequisite_verification_status') throw new RuntimeException('Migration 020 index is invalid.');
    $fk = production_fk('curriculum_subjects', 'fk_curriculum_subject_prereq_verified_by');
    if (!$fk || $fk['column_name'] !== 'prerequisite_verified_by' || $fk['referenced_table_name'] !== 'employees' || $fk['referenced_column_name'] !== 'employee_id' || strtoupper((string)$fk['delete_rule']) !== 'RESTRICT') throw new RuntimeException('Migration 020 foreign key is invalid.');
}
function validate_production_021(): void {
    $expected = [
        ['curriculum_subject_definitions','curriculum_id','int(11)'], ['curriculum_subject_definitions','curriculum_subject_id','int(11)'],
        ['curriculum_subject_definitions','subject_code','varchar(30)'], ['curriculum_subject_definitions','subject_title','varchar(150)'],
        ['curriculum_subject_definitions','academic_units','decimal(4,1)'], ['curriculum_subject_definitions','lecture_hours','decimal(4,1)'],
        ['curriculum_subject_definitions','laboratory_hours','decimal(4,1)'], ['curriculum_subject_definitions','source_reference','varchar(255)'],
        ['petition_groups','curriculum_subject_id','int(11)'], ['petitions','curriculum_subject_id','int(11)'],
    ];
    foreach ($expected as [$table,$column,$type]) { $actual = production_column($table,$column); if (!$actual || strtolower((string)$actual['COLUMN_TYPE']) !== strtolower($type)) throw new RuntimeException("Migration 021 column invalid: {$table}.{$column}"); }
    foreach ([['curriculum_subject_definitions','uq_curriculum_subject_definition_mapping','curriculum_subject_id'],['curriculum_subject_definitions','uq_curriculum_subject_definition_code','curriculum_id,subject_code'],['petition_groups','idx_petition_groups_curriculum_subject','curriculum_subject_id,semester_id'],['petition_groups','idx_petition_groups_subject_semester','subject_id,semester_id'],['petition_groups','uq_petition_group_curriculum_subject_semester','curriculum_subject_id,semester_id'],['petitions','idx_petitions_curriculum_subject','curriculum_subject_id']] as [$table,$name,$columns]) { $actual = production_index($table,$name); if (!$actual || $actual['columns'] !== $columns) throw new RuntimeException("Migration 021 index invalid: {$name}"); }
    foreach ([['curriculum_subject_definitions','fk_curriculum_subject_definition_curriculum','curriculums','curriculum_id'],['curriculum_subject_definitions','fk_curriculum_subject_definition_mapping','curriculum_subjects','curriculum_subject_id'],['petition_groups','fk_petition_groups_curriculum_subject','curriculum_subjects','curriculum_subject_id'],['petitions','fk_petitions_curriculum_subject','curriculum_subjects','curriculum_subject_id']] as [$table,$name,$refTable,$refColumn]) { $actual = production_fk($table,$name); if (!$actual || $actual['referenced_table_name'] !== $refTable || $actual['referenced_column_name'] !== $refColumn || strtoupper((string)$actual['delete_rule']) !== 'RESTRICT') throw new RuntimeException("Migration 021 foreign key invalid: {$name}"); }
}
function production_exec_if_missing(string $table, string $column, string $sql): void {
    if (!production_column($table, $column)) db()->exec($sql);
}

$lockAcquired = false;
try {
    foreach (['schema_versions','curriculum_subjects','employees','curriculums','subjects','petition_groups','petitions'] as $table) if (!production_table_exists($table)) throw new RuntimeException("Required table is missing: {$table}");
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=19')->fetchColumn()) throw new RuntimeException('Migration 019 is not recorded.');
    if ((int)query("SELECT GET_LOCK('evsu_academic_migrations_production',10)")->fetchColumn() !== 1) throw new RuntimeException('Could not acquire the production migration advisory lock.');
    $lockAcquired = true;

    // DDL is deliberately executed one object at a time. Each object is
    // inspected after execution because MariaDB implicitly commits DDL.
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=20')->fetchColumn()) {
        production_exec_if_missing('curriculum_subjects', 'prerequisite_verification_status', "ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_verification_status ENUM('UNVERIFIED','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES') NOT NULL DEFAULT 'UNVERIFIED'");
        production_exec_if_missing('curriculum_subjects', 'prerequisite_verified_by', 'ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_verified_by INT NULL');
        production_exec_if_missing('curriculum_subjects', 'prerequisite_verified_at', 'ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_verified_at DATETIME NULL');
        production_exec_if_missing('curriculum_subjects', 'prerequisite_source_reference', 'ALTER TABLE curriculum_subjects ADD COLUMN prerequisite_source_reference VARCHAR(255) NULL');
        if (!production_index('curriculum_subjects', 'idx_curriculum_subject_prereq_verification')) $pdo->exec('ALTER TABLE curriculum_subjects ADD KEY idx_curriculum_subject_prereq_verification (curriculum_id, prerequisite_verification_status)');
        if (!production_fk('curriculum_subjects', 'fk_curriculum_subject_prereq_verified_by')) $pdo->exec('ALTER TABLE curriculum_subjects ADD CONSTRAINT fk_curriculum_subject_prereq_verified_by FOREIGN KEY (prerequisite_verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT');
        validate_production_020();
        query('INSERT IGNORE INTO schema_versions (version) VALUES (20)');
    } else validate_production_020();
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=20')->fetchColumn()) throw new RuntimeException('Migration 020 was not recorded after validation.');

    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=21')->fetchColumn()) {
        if (!production_table_exists('curriculum_subject_definitions')) $pdo->exec("CREATE TABLE curriculum_subject_definitions (definition_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, curriculum_id INT NOT NULL, curriculum_subject_id INT NOT NULL, subject_code VARCHAR(30) NOT NULL, subject_title VARCHAR(150) NOT NULL, academic_units DECIMAL(4,1) NOT NULL, lecture_hours DECIMAL(4,1) NULL, laboratory_hours DECIMAL(4,1) NULL, source_reference VARCHAR(255) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, CONSTRAINT fk_curriculum_subject_definition_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT, CONSTRAINT fk_curriculum_subject_definition_mapping FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT, UNIQUE KEY uq_curriculum_subject_definition_mapping (curriculum_subject_id), UNIQUE KEY uq_curriculum_subject_definition_code (curriculum_id, subject_code), KEY idx_curriculum_subject_definition_identity (curriculum_id, subject_code, subject_title)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!production_index('curriculum_subject_definitions','uq_curriculum_subject_definition_mapping')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD UNIQUE KEY uq_curriculum_subject_definition_mapping (curriculum_subject_id)');
        if (!production_index('curriculum_subject_definitions','uq_curriculum_subject_definition_code')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD UNIQUE KEY uq_curriculum_subject_definition_code (curriculum_id, subject_code)');
        if (!production_fk('curriculum_subject_definitions','fk_curriculum_subject_definition_curriculum')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD CONSTRAINT fk_curriculum_subject_definition_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT');
        if (!production_fk('curriculum_subject_definitions','fk_curriculum_subject_definition_mapping')) $pdo->exec('ALTER TABLE curriculum_subject_definitions ADD CONSTRAINT fk_curriculum_subject_definition_mapping FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT');
        production_exec_if_missing('petition_groups', 'curriculum_subject_id', 'ALTER TABLE petition_groups ADD COLUMN curriculum_subject_id INT NULL');
        if (!production_index('petition_groups','idx_petition_groups_curriculum_subject')) $pdo->exec('ALTER TABLE petition_groups ADD KEY idx_petition_groups_curriculum_subject (curriculum_subject_id, semester_id)');
        if (!production_index('petition_groups','idx_petition_groups_subject_semester')) $pdo->exec('ALTER TABLE petition_groups ADD KEY idx_petition_groups_subject_semester (subject_id, semester_id)');
        $legacyUnique = production_index('petition_groups', 'subject_id');
        if ($legacyUnique && (int)$legacyUnique['non_unique'] === 0 && $legacyUnique['columns'] === 'subject_id,semester_id') $pdo->exec('ALTER TABLE petition_groups DROP INDEX subject_id');
        if (!production_index('petition_groups','uq_petition_group_curriculum_subject_semester')) $pdo->exec('ALTER TABLE petition_groups ADD UNIQUE KEY uq_petition_group_curriculum_subject_semester (curriculum_subject_id, semester_id)');
        if (!production_fk('petition_groups','fk_petition_groups_curriculum_subject')) $pdo->exec('ALTER TABLE petition_groups ADD CONSTRAINT fk_petition_groups_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT');
        production_exec_if_missing('petitions', 'curriculum_subject_id', 'ALTER TABLE petitions ADD COLUMN curriculum_subject_id INT NULL');
        if (!production_index('petitions','idx_petitions_curriculum_subject')) $pdo->exec('ALTER TABLE petitions ADD KEY idx_petitions_curriculum_subject (curriculum_subject_id)');
        if (!production_fk('petitions','fk_petitions_curriculum_subject')) $pdo->exec('ALTER TABLE petitions ADD CONSTRAINT fk_petitions_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT');
        validate_production_021();
        query('INSERT IGNORE INTO schema_versions (version) VALUES (21)');
    } else validate_production_021();
    if (!(bool)query('SELECT 1 FROM schema_versions WHERE version=21')->fetchColumn()) throw new RuntimeException('Migration 021 was not recorded after validation.');
    echo "Production migrations 020 and 021 completed and validated for {$target}.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Production migration stopped safely: ' . $error->getMessage() . "\n");
    fwrite(STDERR, 'MariaDB DDL implicitly commits; keep the active database in maintenance mode and inspect each object before recovery.\n');
    exit(1);
} finally { if ($lockAcquired) query("SELECT RELEASE_LOCK('evsu_academic_migrations_production')"); }
