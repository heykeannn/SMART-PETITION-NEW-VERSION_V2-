<?php
declare(strict_types=1);

/**
 * One-shot guarded Migration 024 deployment for the explicitly authorized
 * XAMPP EVSU database. Connects to the live and restored-copy sockets, holds
 * application DML in read-only mode, compares every row, applies only 024,
 * verifies pre-existing data, then restores the prior global read_only value.
 */
if (($argv[1] ?? '') !== 'deploy-authorized-024') {
    fwrite(STDERR, "Refusing to run. Expected deploy-authorized-024.\n");
    exit(2);
}
$activeSocket = '/opt/lampp/var/mysql/mysql.sock';
$restoreSocket = '/tmp/phase52_authorized_restore.sock';
$dbName = 'evsu_petition_system';
$migrationPath = dirname(__DIR__) . '/assets/database/migrations/024_student_academic_foundation.sql';
$connect = static function (string $socket, string $db) use ($dbName): PDO {
    $dsn = 'mysql:unix_socket=' . $socket . ($db === '' ? '' : ';dbname=' . $db) . ';charset=utf8mb4';
    return new PDO($dsn, 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
};
$active = $connect($activeSocket, $dbName);
$restore = $connect($restoreSocket, $dbName);
$active->exec("SET SESSION time_zone = '+00:00'");
$restore->exec("SET SESSION time_zone = '+00:00'");
$priorReadOnly = (int)$active->query('SELECT @@GLOBAL.read_only')->fetchColumn();
$locked = false;
$readOnlyChanged = false;
$snapshot = static function (PDO $pdo): array {
    $db = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $tables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    $result = [];
    foreach ($tables as $table) {
        $table = (string)$table;
        $quote = static fn(string $id): string => '`' . str_replace('`', '``', $id) . '`';
        $columns = $pdo->query('SELECT column_name FROM information_schema.columns WHERE table_schema=' . $pdo->quote($db) . ' AND table_name=' . $pdo->quote($table) . ' ORDER BY ordinal_position')->fetchAll(PDO::FETCH_COLUMN);
        $primary = $pdo->query('SELECT column_name FROM information_schema.key_column_usage WHERE table_schema=' . $pdo->quote($db) . ' AND table_name=' . $pdo->quote($table) . " AND constraint_name='PRIMARY' ORDER BY ordinal_position")->fetchAll(PDO::FETCH_COLUMN);
        $ordered = $primary ?: $columns;
        $sql = 'SELECT ' . implode(',', array_map($quote, $columns)) . ' FROM ' . $quote($table) . ' ORDER BY ' . implode(',', array_map($quote, $ordered));
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
        $ctx = hash_init('sha256');
        $canonical = [];
        foreach ($rows as $row) {
            $normalized = array_map(static fn($value) => $value === null ? null : (string)$value, $row);
            $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $canonical[] = $json;
        }
        if (!$primary) sort($canonical, SORT_STRING);
        foreach ($canonical as $json) hash_update($ctx, pack('N', strlen($json)) . $json);
        $result[$table] = ['columns'=>array_values($columns),'primary_key'=>array_values($primary),'rows'=>count($rows),'sha256'=>hash_final($ctx)];
    }
    return $result;
};
try {
    if ((string)$active->query('SELECT DATABASE()')->fetchColumn() !== $dbName) throw new RuntimeException('Active connection is not evsu_petition_system.');
    if ((int)$active->query('SELECT MAX(version) FROM schema_versions')->fetchColumn() !== 23) throw new RuntimeException('Active schema version is not 23.');
    if ((int)$restore->query('SELECT MAX(version) FROM schema_versions')->fetchColumn() !== 23) throw new RuntimeException('Restored backup is not schema version 23.');
    $activeObjects = $active->query("SELECT (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema=DATABASE()) AS routines, (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) AS triggers, (SELECT COUNT(*) FROM information_schema.events WHERE event_schema=DATABASE()) AS events")->fetch();
    $restoreObjects = $restore->query("SELECT (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema=DATABASE()) AS routines, (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) AS triggers, (SELECT COUNT(*) FROM information_schema.events WHERE event_schema=DATABASE()) AS events")->fetch();
    if ($activeObjects !== $restoreObjects) throw new RuntimeException('Routine/trigger/event inventory differs from restored backup.');
    if ($priorReadOnly === 0) { $active->exec('SET GLOBAL read_only=ON'); $readOnlyChanged = true; }
    $active->exec('FLUSH TABLES WITH READ LOCK');
    $locked = true;
    $txCount = (int)$active->query('SELECT COUNT(*) FROM information_schema.innodb_trx')->fetchColumn();
    if ($txCount !== 0) throw new RuntimeException('Active InnoDB transactions remain after the write hold.');
    $before = $snapshot($active);
    $backup = $snapshot($restore);
    if ($before !== $backup) {
        $different = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($backup))) as $table) if (($before[$table] ?? null) !== ($backup[$table] ?? null)) $different[] = $table;
        throw new RuntimeException('Active vs restored full-row comparison failed: ' . implode(', ', $different));
    }
    echo 'pre_migration_full_row_hashes=' . count($before) . ' tables; rows=' . array_sum(array_column($before, 'rows')) . "; exact match\n";
    echo 'database_objects=' . json_encode($activeObjects, JSON_THROW_ON_ERROR) . "; application_write_hold=read_only\n";
    $active->exec('UNLOCK TABLES');
    $locked = false;
    $sql = file_get_contents($migrationPath);
    if ($sql === false) throw new RuntimeException('Could not read Migration 024.');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) $active->exec($statement);
    if ((int)$active->query('SELECT COUNT(*) FROM schema_versions WHERE version=24')->fetchColumn() !== 1) throw new RuntimeException('Migration 024 schema version row missing.');
    $after = $snapshot($active);
    $preserved = 0;
    $differences = [];
    foreach ($before as $table => $prior) {
        if (!isset($after[$table])) { $differences[] = $table . ':table-missing'; continue; }
        $new = $after[$table];
        foreach ($prior['columns'] as $column) if (!in_array($column, $new['columns'], true)) $differences[] = $table . ':column-missing:' . $column;
        $select = implode(',', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $prior['columns']));
        $order = $prior['primary_key'] ?: $prior['columns'];
        $orderSql = implode(',', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $order));
        $where = $table === 'schema_versions' ? ' WHERE version<>24' : '';
        $rows = $active->query('SELECT ' . $select . ' FROM `' . str_replace('`','``',$table) . '`' . $where . ' ORDER BY ' . $orderSql)->fetchAll(PDO::FETCH_NUM);
        $ctx = hash_init('sha256'); $canonical = [];
        foreach ($rows as $row) $canonical[] = json_encode(array_map(static fn($v) => $v === null ? null : (string)$v, $row), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        if (!$prior['primary_key']) sort($canonical, SORT_STRING);
        foreach ($canonical as $json) hash_update($ctx, pack('N', strlen($json)) . $json);
        if (count($rows) !== $prior['rows'] || !hash_equals($prior['sha256'], hash_final($ctx))) $differences[] = $table . ':prior-row-hash-changed';
        else $preserved++;
    }
    $checks = [
        'cohort_table'=>(bool)$active->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_applicable_cohorts'")->fetchColumn(),
        'profile_fields'=>(int)$active->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='student_academic_profiles' AND column_name IN ('admission_academic_year','admission_evidence_proof_id','curriculum_assignment_status','curriculum_assignment_source_reference','curriculum_assignment_verified_by','curriculum_assignment_verified_at','standing_verification_status','fourth_year_standing_met','standing_evidence_proof_id','standing_source_reference','standing_verified_by','standing_verified_at')")->fetchColumn() === 12,
        'summer_midyear'=>str_contains((string)$active->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='semesters' AND column_name='semester'")->fetchColumn(), 'Midyear') && str_contains((string)$active->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='student_academic_profiles' AND column_name='target_petition_semester'")->fetchColumn(), 'Summer'),
        'cohort_fks'=>(int)$active->query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name='curriculum_applicable_cohorts'")->fetchColumn() === 2,
        'profile_fks'=>(int)$active->query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name='student_academic_profiles' AND constraint_name IN ('fk_sap_curriculum_assignment_verifier','fk_sap_admission_evidence','fk_sap_standing_evidence','fk_sap_standing_verifier')")->fetchColumn() === 4,
        // InnoDB creates support indexes for both FKs in addition to the
        // explicit primary/unique/program indexes, so assert the required
        // named indexes rather than an exact total index count.
        'cohort_indexes'=>(int)$active->query("SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='curriculum_applicable_cohorts' AND index_name IN ('PRIMARY','uq_curriculum_applicable_cohort','idx_applicable_cohort_program_year')")->fetchColumn() === 3,
        'prior_records_preserved'=>$preserved === count($before) && !$differences,
        'student_records_same'=>$before['students']['sha256'] === $after['students']['sha256'],
        'petition_records_same'=>$before['petitions']['sha256'] === $after['petitions']['sha256'],
        'curriculum_one_inactive'=>(int)$active->query('SELECT is_active FROM curriculums WHERE curriculum_id=1')->fetchColumn() === 0,
    ];
    echo 'post_migration_schema_version=' . (int)$active->query('SELECT MAX(version) FROM schema_versions')->fetchColumn() . "\n";
    echo 'post_migration_preserved=' . $preserved . '/' . count($before) . ' original table hashes; differences=' . json_encode($differences, JSON_THROW_ON_ERROR) . "\n";
    echo 'post_migration_checks=' . json_encode($checks, JSON_THROW_ON_ERROR) . "\n";
    if (in_array(false, $checks, true)) throw new RuntimeException('A post-migration structural or preservation check failed.');
} finally {
    if ($locked) { try { $active->exec('UNLOCK TABLES'); } catch (Throwable) {} }
    if ($readOnlyChanged) { try { $active->exec('SET GLOBAL read_only=OFF'); } catch (Throwable $restoreError) { fwrite(STDERR, 'CRITICAL: could not restore read_only state: ' . $restoreError->getMessage() . "\n"); } }
}
