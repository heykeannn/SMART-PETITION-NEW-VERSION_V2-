<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/database_schema.php';

$force = in_array('--force', $argv, true);
$migrateUser = env('MIGRATE_DB_USERNAME');
$migratePass = env('MIGRATE_DB_PASSWORD');
if ($migrateUser !== '') {
    // Dedicated migration account: needs ALTER/CREATE privileges.
    $pdo = new PDO(
        'mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306')
        . ';dbname=' . env('DB_DATABASE', 'evsu_petition_system') . ';charset=utf8mb4',
        $migrateUser,
        $migratePass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );
} else {
    $pdo = db();
}
$lockName = 'evsu_migration_013_academic_programs';
$lockAcquired = (int)$pdo->query("SELECT GET_LOCK('{$lockName}', 10)")->fetchColumn();
if ($lockAcquired !== 1) {
    fwrite(STDERR, "Migration stopped: another migration process holds the lock.\n");
    exit(1);
}

$status = 0;
try {
    $installed = (bool)$pdo->query('SELECT 1 FROM schema_versions WHERE version=13')->fetchColumn();
    if ($installed && !$force) {
        echo "Migration 013 is already installed.\n";
    } else {
        $migrationFile = dirname(__DIR__) . '/assets/database/migrations/013_academic_program_management.sql';
        if (!is_file($migrationFile)) throw new RuntimeException('Migration definition file is missing.');
        foreach (['departments', 'programs', 'students', 'subject_programs'] as $table) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $check->execute([$table]);
            $exists = (int)$check->fetchColumn();
            if ($exists !== 1) throw new RuntimeException('Required table is missing: ' . $table);
        }
        $sql = preg_replace('/^--.*$/m', '', (string)file_get_contents($migrationFile));
        foreach (explode(';', (string)$sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '') continue;
            // The seed is now available; check collisions before changing any program.
            if (str_starts_with($statement, 'UPDATE programs p')) {
                $conflict = $pdo->query("SELECT p.program_id FROM programs p
                    JOIN tmp_evsu_programs t ON p.program_code=t.program_code
                    WHERE p.program_name<>t.program_name
                    AND NOT (t.program_code='BSIT' AND p.program_name='Demo Bachelor of Science in Information Technology') LIMIT 1")->fetchColumn();
                if ($conflict !== false) throw new RuntimeException('Program code/name conflict at ID ' . $conflict . '. Review manually; no programs were changed.');
                $duplicates = $pdo->query("SELECT t.program_name FROM tmp_evsu_programs t
                    JOIN programs p ON p.program_name=t.program_name OR p.program_code=t.program_code
                        OR (t.program_code='BSIT' AND (p.program_code='DEMO-BSIT'
                            OR p.program_name='Demo Bachelor of Science in Information Technology'))
                    GROUP BY t.program_code,t.program_name HAVING COUNT(*)>1 LIMIT 1")->fetchColumn();
                if ($duplicates !== false) throw new RuntimeException('Conflicting existing programs: ' . $duplicates . '. Preserve their IDs and reconcile manually.');
                $codeReferences = $pdo->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
                    WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='programs'
                    AND REFERENCED_COLUMN_NAME='program_code'")->fetchColumn();
                if ((int)$codeReferences > 0 && $pdo->query("SELECT 1 FROM programs WHERE program_code='DEMO-BSIT'")->fetchColumn()) {
                    throw new RuntimeException('Demo program code has foreign-key references. Review before renaming.');
                }
            }
            if ($statement === 'COMMIT') validate_database_schema($pdo);
            $pdo->exec($statement);
        }
        echo "Migration 013 installed.\n";
    }

    $summary = [
        'departments' => (int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn(),
        'programs_total' => (int)$pdo->query('SELECT COUNT(*) FROM programs')->fetchColumn(),
        'programs_active' => (int)$pdo->query('SELECT COUNT(*) FROM programs WHERE is_active=1')->fetchColumn(),
        'demo_programs' => (int)$pdo->query("SELECT COUNT(*) FROM programs WHERE program_name LIKE '%Demo%'")->fetchColumn(),
        'students_with_program' => (int)$pdo->query('SELECT COUNT(*) FROM students s JOIN programs p ON p.program_id=s.program_id')->fetchColumn(),
        'subject_links' => (int)$pdo->query('SELECT COUNT(*) FROM subject_programs')->fetchColumn(),
        'petitions' => (int)$pdo->query('SELECT COUNT(*) FROM petitions')->fetchColumn(),
    ];
    foreach ($summary as $label => $value) echo $label . ': ' . $value . PHP_EOL;
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $message = $error->getMessage();
    if (str_contains($message, '1142')) {
        $message .= ' Set MIGRATE_DB_USERNAME/MIGRATE_DB_PASSWORD to an account with ALTER privilege.';
    }
    fwrite(STDERR, 'Migration 013 failed: ' . $message . PHP_EOL);
    $status = 1;
} finally {
    $pdo->query("SELECT RELEASE_LOCK('{$lockName}')");
}
exit($status);
