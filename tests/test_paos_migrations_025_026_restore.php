<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$socket = getenv('PAOS_TEST_SOCKET') ?: '/opt/lampp/var/mysql/mysql.sock';
$user = getenv('PAOS_TEST_DB_USER') ?: 'root';
$password = getenv('PAOS_TEST_DB_PASS') ?: '';
$sourceDb = 'evsu_petition_system';
$testDb = 'evsu_paos_025_026_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
$root = new PDO('mysql:unix_socket=' . $socket . ';charset=utf8mb4', $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$privateDir = rtrim(sys_get_temp_dir(), '/') . '/paos-025-026-' . bin2hex(random_bytes(6));
$dumpPath = $privateDir . '/active-before-migrations.sql';
$databaseCreated = false;
$dumpHandle = null;

function paos_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function paos_run_process(array $command, $stdin, $stdout, $stderr): int {
    $process = proc_open($command, [0=>$stdin,1=>$stdout,2=>$stderr], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start database utility.');
    foreach ($pipes as $pipe) fclose($pipe);
    return proc_close($process);
}
function paos_migration(PDO $pdo, string $path): void {
    $sql = file_get_contents($path);
    if (!is_string($sql)) throw new RuntimeException('Could not read migration: ' . basename($path));
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $pdo->exec($statement);
    }
}

try {
    if (!is_dir($privateDir) && !mkdir($privateDir,0700,true)) throw new RuntimeException('Could not create protected backup directory.');
    chmod($privateDir,0700);
    $dumpHandle = fopen($dumpPath,'xb');
    if (!is_resource($dumpHandle)) throw new RuntimeException('Could not create protected SQL backup.');
    $stderr = fopen('php://temp','w+b');
    $dumpStatus = paos_run_process(['/opt/lampp/bin/mysqldump','--user=' . $user,'--protocol=socket','--socket=' . $socket,'--single-transaction','--routines','--triggers','--events','--hex-blob','--default-character-set=utf8mb4',$sourceDb],['pipe','r'],$dumpHandle,$stderr);
    fclose($dumpHandle); $dumpHandle = null;
    rewind($stderr); $dumpError = stream_get_contents($stderr); fclose($stderr);
    if ($dumpStatus !== 0 || !is_file($dumpPath) || filesize($dumpPath) < 1000) throw new RuntimeException('Protected active-database dump failed: ' . trim((string)$dumpError));
    chmod($dumpPath,0600);
    $backupHash = hash_file('sha256',$dumpPath);
    $sourceCounts = [];
    foreach ($root->query('SHOW FULL TABLES FROM `' . $sourceDb . '`') as $row) {
        $table = (string)$row[0];
        if (($row[1] ?? 'BASE TABLE') !== 'BASE TABLE') continue;
        $sourceCounts[$table] = (int)$root->query('SELECT COUNT(*) FROM `' . $sourceDb . '`.`' . str_replace('`','``',$table) . '`')->fetchColumn();
    }
    $sourcePaosFingerprint = (string)$root->query("SELECT SHA2(GROUP_CONCAT(CONCAT_WS('|',paos_id,group_id,control_no,current_version,status) ORDER BY paos_id SEPARATOR ';'),256) FROM `{$sourceDb}`.paos_documents")->fetchColumn();
    $sourceAssessmentFingerprint = (string)$root->query("SELECT SHA2(GROUP_CONCAT(CONCAT_WS('|',group_assessment_id,group_id,rate_basis,rate_amount,COALESCE(teaching_hours,'NULL'),total_amount,student_count,status) ORDER BY group_assessment_id SEPARATOR ';'),256) FROM `{$sourceDb}`.group_assessments")->fetchColumn();

    $quoted = '`' . $testDb . '`';
    $root->exec("CREATE DATABASE {$quoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $databaseCreated = true;
    $stderr = fopen('php://temp','w+b');
    $input = fopen($dumpPath,'rb');
    $restoreStatus = paos_run_process(['/opt/lampp/bin/mysql','--user=' . $user,'--protocol=socket','--socket=' . $socket,'--default-character-set=utf8mb4','--database=' . $testDb],$input,['pipe','w'],$stderr);
    fclose($input);
    rewind($stderr); $restoreError = stream_get_contents($stderr); fclose($stderr);
    if ($restoreStatus !== 0) throw new RuntimeException('Backup restore failed: ' . trim((string)$restoreError));

    $pdo = new PDO('mysql:unix_socket=' . $socket . ';dbname=' . $testDb . ';charset=utf8mb4',$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $restoredVersions = $pdo->query('SELECT version FROM schema_versions ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
    $sourceVersion = (int)$root->query("SELECT MAX(version) FROM `{$sourceDb}`.schema_versions")->fetchColumn();
    paos_assert(in_array(24,array_map('intval',$restoredVersions),true) && !in_array(25,array_map('intval',$restoredVersions),true) && !in_array(26,array_map('intval',$restoredVersions),true),
        'Fresh restored database does not contain the expected pre-025/026 assessment schema.');
    paos_assert((int)end($restoredVersions) === $sourceVersion,'Restored backup version ledger does not match its live source.');
    $restoredPaosFingerprint = (string)$pdo->query("SELECT SHA2(GROUP_CONCAT(CONCAT_WS('|',paos_id,group_id,control_no,current_version,status) ORDER BY paos_id SEPARATOR ';'),256) FROM paos_documents")->fetchColumn();
    $restoredAssessmentFingerprint = (string)$pdo->query("SELECT SHA2(GROUP_CONCAT(CONCAT_WS('|',group_assessment_id,group_id,rate_basis,rate_amount,COALESCE(teaching_hours,'NULL'),total_amount,student_count,status) ORDER BY group_assessment_id SEPARATOR ';'),256) FROM group_assessments")->fetchColumn();
    paos_assert($restoredPaosFingerprint === $sourcePaosFingerprint,'Restored PAOS record/control-number fingerprint differs from active source.');
    paos_assert($restoredAssessmentFingerprint === $sourceAssessmentFingerprint,'Restored legacy assessment fingerprint differs from active source.');

    paos_migration($pdo,dirname(__DIR__) . '/assets/database/migrations/025_paos_accounting_approval_revisions.sql');
    paos_migration($pdo,dirname(__DIR__) . '/assets/database/migrations/026_accounting_paos_subject_formula.sql');
    $versions = $pdo->query('SELECT version FROM schema_versions ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
    paos_assert(in_array(25,array_map('intval',$versions),true) && in_array(26,array_map('intval',$versions),true)
        && in_array($sourceVersion,array_map('intval',$versions),true),'Schema version ledger omitted the pending migrations or the original source version.');

    $paosAfter = (string)$pdo->query("SELECT SHA2(GROUP_CONCAT(CONCAT_WS('|',paos_id,group_id,control_no,current_version,status) ORDER BY paos_id SEPARATOR ';'),256) FROM paos_documents")->fetchColumn();
    $assessmentsAfter = (string)$pdo->query("SELECT SHA2(GROUP_CONCAT(CONCAT_WS('|',group_assessment_id,group_id,rate_basis,rate_amount,COALESCE(teaching_hours,'NULL'),total_amount,student_count,status) ORDER BY group_assessment_id SEPARATOR ';'),256) FROM group_assessments")->fetchColumn();
    paos_assert($paosAfter === $sourcePaosFingerprint,'Migration changed a PAOS record or control number.');
    paos_assert($assessmentsAfter === $sourceAssessmentFingerprint,'Migration changed legacy assessment records.');

    $sourceTables = array_keys($sourceCounts);
    foreach ($sourceTables as $table) {
        $restoredCount = (int)$pdo->query('SELECT COUNT(*) FROM `' . str_replace('`','``',$table) . '`')->fetchColumn();
        $allowed = $sourceCounts[$table] + ($table === 'schema_versions' ? 2 : 0);
        paos_assert($restoredCount === $allowed,'Unexpected row count after migrations in ' . $table . '.');
    }
    $sourceForeignKeys = (int)$root->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='{$sourceDb}' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    $cloneForeignKeys = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL')->fetchColumn();
    paos_assert($sourceForeignKeys === $cloneForeignKeys,'Migration unexpectedly changed foreign-key count.');
    $fks = $pdo->query("SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll();
    foreach ($fks as $fk) {
        $sql = 'SELECT COUNT(*) FROM `' . str_replace('`','``',(string)$fk['TABLE_NAME']) . '` child LEFT JOIN `' . str_replace('`','``',(string)$fk['REFERENCED_TABLE_NAME']) . '` parent ON child.`' . str_replace('`','``',(string)$fk['COLUMN_NAME']) . '`=parent.`' . str_replace('`','``',(string)$fk['REFERENCED_COLUMN_NAME']) . '` WHERE child.`' . str_replace('`','``',(string)$fk['COLUMN_NAME']) . '` IS NOT NULL AND parent.`' . str_replace('`','``',(string)$fk['REFERENCED_COLUMN_NAME']) . '` IS NULL';
        paos_assert((int)$pdo->query($sql)->fetchColumn() === 0,'Orphan foreign-key value found in ' . $fk['TABLE_NAME'] . '.' . $fk['COLUMN_NAME']);
    }
    $required = ['curriculum_units','number_of_weeks','subject_type','subject_multiplier','unrounded_total'];
    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='group_assessments'")->fetchAll(PDO::FETCH_COLUMN);
    paos_assert(count(array_intersect($required,$columns)) === count($required),'Migration 026 financial snapshot fields are incomplete.');
    $indexNames = $pdo->query("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='paos_document_versions'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['uq_paos_version','uq_paos_approval','uq_paos_file','uq_paos_approval_stage','uq_paos_assessment_preview','idx_paos_version_assessment'] as $index) {
        paos_assert(in_array($index,$indexNames,true),'Required PAOS index is missing: ' . $index);
    }
    $legacyCount = (int)$pdo->query("SELECT COUNT(*) FROM group_assessments WHERE teaching_hours IS NOT NULL AND curriculum_units IS NULL AND status IN ('draft','issued')")->fetchColumn();
    $activeVersionAfter = (int)$root->query("SELECT MAX(version) FROM `{$sourceDb}`.schema_versions")->fetchColumn();
    paos_assert($activeVersionAfter === $sourceVersion,'Active database schema changed during isolated migration test.');

    echo "PASS: fresh protected backup restored to {$testDb}; Migrations 025 and 026 applied additively while preserving source schema version {$sourceVersion}; {$sourceForeignKeys} foreign keys retained with no orphans; PAOS/control-number and legacy assessment fingerprints preserved; source table row counts retained (except two schema-version records); required snapshot fields and revision indexes exist.\n";
    echo 'BACKUP=' . $dumpPath . "\nBACKUP_SHA256=" . $backupHash . "\nBACKUP_MODE=0600; BACKUP_BYTES=" . filesize($dumpPath) . "\nLEGACY_ASSESSMENT_ROWS=" . $legacyCount . "\nACTIVE_SCHEMA_VERSION=" . $activeVersionAfter . "\n";
} finally {
    if (isset($pdo) && $databaseCreated) $pdo = null;
    if ($databaseCreated && getenv('PAOS_KEEP_TEST_DB') !== '1') $root->exec('DROP DATABASE IF EXISTS `' . str_replace('`','``',$testDb) . '`');
    if (is_resource($dumpHandle)) fclose($dumpHandle);
}
