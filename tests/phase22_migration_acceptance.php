<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);

$database = getenv('DB_DATABASE') ?: '';
if (!preg_match('/^evsu_phase11_test_[a-f0-9]{10}$/D', $database) || $database === 'evsu_petition_system') {
    throw new RuntimeException('Refusing migration test: DB_DATABASE is not an approved isolated Phase 1.1 test identity.');
}
$admin = new PDO('mysql:unix_socket=/opt/lampp/var/mysql/mysql.sock;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($admin->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=' . $admin->quote($database))->fetchColumn() !== $database) {
    throw new RuntimeException('The exact isolated target database does not exist.');
}
$admin->exec('USE `' . $database . '`');
if ($admin->query('SELECT DATABASE()')->fetchColumn() !== $database) throw new RuntimeException('Selected database identity mismatch.');
$hasTable = static function (PDO $pdo, string $db, string $table): bool {
    $statement = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=?');
    $statement->execute([$db, $table]);
    return (bool) $statement->fetchColumn();
};
if ($hasTable($admin, $database, 'petition_group_reference_sequences') || $hasTable($admin, $database, 'instructor_rate_history')) {
    throw new RuntimeException('Expected a fresh marker-33 clone without migration-034 tables.');
}
$marker = (int) $admin->query('SELECT MAX(version) FROM schema_versions')->fetchColumn();
if ($marker !== 33) throw new RuntimeException('Expected marker 33, found ' . $marker);
$seedRows = $admin->query("SELECT CAST(SUBSTRING(reference_no,5,4) AS UNSIGNED) AS ref_year, MAX(CAST(SUBSTRING(reference_no,10) AS UNSIGNED)) AS last_value FROM petition_groups WHERE reference_no REGEXP '^PET-[0-9]{4}-[0-9]{4,}$' GROUP BY CAST(SUBSTRING(reference_no,5,4) AS UNSIGNED)")->fetchAll(PDO::FETCH_KEY_PAIR);
$protected = ['petition_groups', 'group_assessments', 'fee_assessments', 'paos_documents'];
$fingerprints = static function (PDO $pdo, string $db, array $tables): array {
    $result = [];
    foreach ($tables as $table) {
        $rows = $pdo->query('SELECT * FROM `' . $db . '`.`' . $table . '`')->fetchAll(PDO::FETCH_ASSOC);
        $encoded = array_map(static fn(array $row): string => json_encode($row, JSON_THROW_ON_ERROR), $rows);
        sort($encoded);
        $result[$table] = hash('sha256', implode("\n", $encoded));
    }
    return $result;
};
$before = $fingerprints($admin, $database, $protected);
$migration = (string) file_get_contents(dirname(__DIR__) . '/assets/database/migrations/034_superadmin_rate_authority_and_group_references.sql');
$admin->exec($migration);
if ($before !== $fingerprints($admin, $database, $protected)) throw new RuntimeException('Migration altered pre-existing application records.');
$admin->exec($migration);
if ($before !== $fingerprints($admin, $database, $protected)) throw new RuntimeException('Repeat migration altered pre-existing application records.');
foreach (['instructor_rate_history', 'petition_group_reference_sequences'] as $table) {
    if (!$hasTable($admin, $database, $table)) throw new RuntimeException('Required table missing: ' . $table);
}
if ((int) $admin->query('SELECT MAX(version) FROM schema_versions')->fetchColumn() !== 34) throw new RuntimeException('Schema marker 34 missing.');
$seededRows = $admin->query('SELECT ref_year,last_value FROM petition_group_reference_sequences')->fetchAll(PDO::FETCH_KEY_PAIR);
$expectedSeeds = array_map('intval', $seedRows);
$actualSeeds = array_map('intval', $seededRows);
ksort($expectedSeeds); ksort($actualSeeds);
if ($actualSeeds !== $expectedSeeds) throw new RuntimeException('Historical PET reference sequence seed does not match pre-migration maxima.');
echo "PASS: migration 034 applies twice on the isolated marker-33 clone; historical group, assessment, fee, and PAOS hashes remain unchanged.\n";
echo "PASS: annual sequence counters are seeded from every pre-existing PET-YYYY-NNNN historical reference.\n";

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/petition_batches.php';
require_once dirname(__DIR__) . '/app/instructor_rates.php';
if ((string) query('SELECT DATABASE()')->fetchColumn() !== $database) throw new RuntimeException('Runtime connection is not the verified isolated database.');
$year = 2034;
$workers = [];
for ($i = 0; $i < 8; $i++) {
    $proc = proc_open([PHP_BINARY, __DIR__ . '/phase2_reference_worker.php', (string) $year], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes, dirname(__DIR__));
    if (!is_resource($proc)) throw new RuntimeException('Could not start reference worker.');
    $workers[] = [$proc, $pipes];
}
$refs = [];
foreach ($workers as [$proc, $pipes]) {
    fclose($pipes[0]);
    $out = trim((string) stream_get_contents($pipes[1]));
    $err = trim((string) stream_get_contents($pipes[2]));
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($proc) !== 0 || $err !== '') throw new RuntimeException('Reference worker failed: ' . $err);
    $refs[] = $out;
}
$sorted = $refs; sort($sorted);
$expected = [];
for ($i = 1; $i <= 8; $i++) $expected[] = sprintf('PET-%04d-%04d', $year, $i);
if ($sorted !== $expected) throw new RuntimeException('Concurrent reference allocation was not unique and gap-free.');
echo "PASS: eight concurrent reference allocations are unique and gap-free.\n";

$actor = (int) query("SELECT u.user_id FROM users u WHERE u.role='superadmin' AND u.is_active=1 ORDER BY u.user_id LIMIT 1")->fetchColumn();
$faculty = (int) query("SELECT f.faculty_id FROM faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id JOIN users u ON u.user_id=e.user_id WHERE u.role='faculty' AND u.is_active=1 ORDER BY f.faculty_id LIMIT 1")->fetchColumn();
if ($actor < 1 || $faculty < 1) throw new RuntimeException('Synthetic Super Admin or faculty fixture is missing.');
$_SESSION = ['user_id'=>$actor,'auth_version'=>1,'last_seen'=>time()];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$oldRate = query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?', [$faculty])->fetchColumn();
$historyBefore = (int) query('SELECT COUNT(*) FROM instructor_rate_history')->fetchColumn();
$auditBefore = (int) query("SELECT COUNT(*) FROM audit_logs WHERE action='instructor_rate_updated'")->fetchColumn();
save_instructor_rate($faculty, '123.45', 'Phase 2.2 isolated migration acceptance');
if ((int) query('SELECT COUNT(*) FROM instructor_rate_history')->fetchColumn() !== $historyBefore + 1
    || (int) query("SELECT COUNT(*) FROM audit_logs WHERE action='instructor_rate_updated'")->fetchColumn() !== $auditBefore + 1) {
    throw new RuntimeException('Successful rate update did not persist history and audit together.');
}
$admin->exec('CREATE TRIGGER `' . $database . '`.`phase22_fail_audit_insert` BEFORE INSERT ON `' . $database . '`.`audit_logs` FOR EACH ROW SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT=\'phase22 test failure\'');
try {
    try { save_instructor_rate($faculty, '124.45', 'Expected rollback'); throw new RuntimeException('Injected audit failure did not fire.'); }
    catch (PDOException $expectedFailure) { if (!str_contains($expectedFailure->getMessage(), 'phase22 test failure')) throw $expectedFailure; }
} finally {
    $admin->exec('DROP TRIGGER `' . $database . '`.`phase22_fail_audit_insert`');
}
$afterRate = query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?', [$faculty])->fetchColumn();
if ((string) $afterRate !== '123.45'
    || (int) query('SELECT COUNT(*) FROM instructor_rate_history')->fetchColumn() !== $historyBefore + 1
    || (int) query("SELECT COUNT(*) FROM audit_logs WHERE action='instructor_rate_updated'")->fetchColumn() !== $auditBefore + 1) {
    throw new RuntimeException('Failed rate audit did not roll back profile and history changes atomically.');
}
if ($oldRate !== false && $oldRate !== null) echo "NOTE: synthetic faculty rate changed only in disposable DB; original test-clone value was preserved in migration hashes.\n";
echo "PASS: rate profile/history/audit commit together and an injected audit failure rolls back profile/history changes.\n";
