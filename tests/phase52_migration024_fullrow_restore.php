<?php
declare(strict_types=1);

// Run only against the isolated socket created for Phase 5.2, never the live .env DB.
if (!isset($argv[1]) || !in_array($argv[1], ['snapshot', 'migrate-compare', 'verify-only'], true)) {
    fwrite(STDERR, "Usage: php phase52_migration024_fullrow_restore.php snapshot|migrate-compare|verify-only\n");
    exit(2);
}
$socket = getenv('PHASE52_SOCKET') ?: '/tmp/phase52_restore.sock';
$pdo = new PDO('mysql:unix_socket=' . $socket . ';dbname=evsu_petition_system;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->exec("SET SESSION time_zone = '+00:00'");
$tables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);

$snapshot = static function (PDO $pdo, array $tables): array {
    $result = [];
    foreach ($tables as $table) {
        $quotedTable = '`' . str_replace('`', '``', (string)$table) . '`';
        $columns = $pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=" . $pdo->quote((string)$table) . ' ORDER BY ordinal_position')->fetchAll(PDO::FETCH_COLUMN);
        $primary = $pdo->query("SELECT column_name FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name=" . $pdo->quote((string)$table) . " AND constraint_name='PRIMARY' ORDER BY ordinal_position")->fetchAll(PDO::FETCH_COLUMN);
        $select = implode(',', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $columns));
        $order = $primary ?: $columns;
        $orderSql = implode(',', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $order));
        $rows = $pdo->query("SELECT {$select} FROM {$quotedTable} ORDER BY {$orderSql}")->fetchAll(PDO::FETCH_NUM);
        $canonical = [];
        foreach ($rows as $row) {
            // Preserve NULL separately and normalize all scalar SQL values to UTF-8 strings.
            $normalized = array_map(static fn($v) => $v === null ? null : (string)$v, $row);
            $canonical[] = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        }
        if (!$primary) sort($canonical, SORT_STRING);
        $ctx = hash_init('sha256');
        foreach ($canonical as $rowJson) { hash_update($ctx, pack('N', strlen($rowJson)) . $rowJson); }
        $result[$table] = ['columns'=>$columns, 'primary_key'=>$primary, 'rows'=>count($canonical), 'sha256'=>hash_final($ctx)];
    }
    return $result;
};

$snapshotFile = getenv('PHASE52_HASH_SNAPSHOT') ?: '/tmp/phase52_schema23_fullrow_hashes.json';
if ($argv[1] === 'snapshot') {
    $before = $snapshot($pdo, $tables);
    file_put_contents($snapshotFile, json_encode($before, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'restored_schema=' . (string)$pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";
    echo 'tables_hashed=' . count($before) . "\n";
    echo 'rows_hashed=' . array_sum(array_column($before, 'rows')) . "\n";
    exit;
}

$before = json_decode((string)file_get_contents($snapshotFile), true, 512, JSON_THROW_ON_ERROR);
if ($argv[1] === 'migrate-compare') {
    $migration = file_get_contents(__DIR__ . '/../assets/database/migrations/024_student_academic_foundation.sql');
    if ($migration === false) throw new RuntimeException('Migration 024 could not be read.');
    $migration = preg_replace('/^\s*--.*$/m', '', $migration);
    foreach (array_filter(array_map('trim', explode(';', (string)$migration))) as $statement) $pdo->exec($statement);
}

$matches = [];
$failures = [];
foreach ($before as $table => $prior) {
    $quotedTable = '`' . str_replace('`', '``', $table) . '`';
    $columnsNow = $pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=" . $pdo->quote($table) . ' ORDER BY ordinal_position')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($prior['columns'] as $column) {
        if (!in_array($column, $columnsNow, true)) throw new RuntimeException("Existing column removed: {$table}.{$column}");
    }
    $select = implode(',', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $prior['columns']));
    $order = $prior['primary_key'] ?: $prior['columns'];
    $orderSql = implode(',', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $order));
    $where = $table === 'schema_versions' ? ' WHERE version<>24' : '';
    $rows = $pdo->query("SELECT {$select} FROM {$quotedTable}{$where} ORDER BY {$orderSql}")->fetchAll(PDO::FETCH_NUM);
    $canonical = [];
    foreach ($rows as $row) {
        $normalized = array_map(static fn($v) => $v === null ? null : (string)$v, $row);
        $canonical[] = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
    if (!$prior['primary_key']) sort($canonical, SORT_STRING);
    $ctx = hash_init('sha256');
    foreach ($canonical as $rowJson) { hash_update($ctx, pack('N', strlen($rowJson)) . $rowJson); }
    $afterHash = hash_final($ctx);
    $ok = count($canonical) === (int)$prior['rows'] && hash_equals((string)$prior['sha256'], $afterHash);
    $matches[$table] = $ok;
    if (!$ok) $failures[$table] = ['before_rows'=>$prior['rows'], 'after_rows'=>count($canonical), 'before_sha256'=>$prior['sha256'], 'after_sha256'=>$afterHash];
}
$required = [
    'version24' => (int)$pdo->query('SELECT COUNT(*) FROM schema_versions WHERE version=24')->fetchColumn() === 1,
    'cohort_table' => (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_applicable_cohorts'")->fetchColumn(),
    'cohort_foreign_keys' => (int)$pdo->query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name='curriculum_applicable_cohorts'")->fetchColumn() === 2,
    'profile_new_fields' => (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='student_academic_profiles' AND column_name IN ('admission_academic_year','admission_evidence_proof_id','curriculum_assignment_status','curriculum_assignment_source_reference','curriculum_assignment_verified_by','curriculum_assignment_verified_at','standing_verification_status','fourth_year_standing_met','standing_evidence_proof_id','standing_source_reference','standing_verified_by','standing_verified_at')")->fetchColumn() === 12,
    'profile_defaults' => trim((string)$pdo->query("SELECT column_default FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='student_academic_profiles' AND column_name='curriculum_assignment_status'")->fetchColumn(), "'\"") === 'UNVERIFIED' && trim((string)$pdo->query("SELECT column_default FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='student_academic_profiles' AND column_name='standing_verification_status'")->fetchColumn(), "'\"") === 'UNVERIFIED',
    'proof_purpose' => (bool)$pdo->query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='academic_proofs' AND column_name='evidence_purpose'")->fetchColumn(),
    'cohort_keys' => (int)$pdo->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='curriculum_applicable_cohorts' AND index_name IN ('PRIMARY','uq_curriculum_applicable_cohort','idx_applicable_cohort_program_year')")->fetchColumn() >= 3,
    'composite_program_key' => (bool)$pdo->query("SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='curriculums' AND index_name='uq_curriculum_program_identity' AND seq_in_index=2 AND column_name='program_id'")->fetchColumn(),
    'assignment_proof_fk' => (bool)$pdo->query("SELECT 1 FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name='student_academic_profiles' AND constraint_name='fk_sap_admission_evidence'")->fetchColumn(),
    'summer_midyear_enums' => str_contains((string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='semesters' AND column_name='semester'")->fetchColumn(), 'Midyear') && str_contains((string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='student_academic_profiles' AND column_name='target_petition_semester'")->fetchColumn(), 'Summer'),
];
echo 'tables_compared=' . count($matches) . "\n";
echo 'full_row_hash_matches=' . count(array_filter($matches)) . '/' . count($matches) . "\n";
echo 'migration_checks=' . json_encode($required, JSON_THROW_ON_ERROR) . "\n";
echo $argv[1] === 'migrate-compare' ? "expected_schema_change=schema_versions adds migration version 24; prior version rows hash-checked unchanged\n" : "schema_versions version 24 confirmed; all original version rows hash-checked unchanged\n";
echo 'row_hash_failures=' . json_encode($failures, JSON_THROW_ON_ERROR) . "\n";
if (in_array(false, $matches, true) || in_array(false, $required, true)) exit(1);
