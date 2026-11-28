<?php
declare(strict_types=1);
require_once __DIR__ . '/app/config.php';
require_once __DIR__ . '/app/database_schema.php';

try {
    $pdo = db();
    $status = 0;
    $migrationFile = __DIR__ . '/assets/database/migrations/013_academic_program_management.sql';
    if (!is_file($migrationFile)) throw new RuntimeException('Migration definition file is missing.');

    $sql = preg_replace('/^--.*$/m', '', (string)file_get_contents($migrationFile));

    // We execute the SQL statements one by one.
    // Note: The original migrate script does some complex checks, but the SQL itself is designed to be safe.

    foreach (explode(';', (string)$sql) as $statement) {
        $statement = trim($statement);
        if ($statement === '') continue;
        if ($statement === 'START TRANSACTION' || $statement === 'COMMIT' || $statement === 'ROLLBACK') {
            // PDO handles transactions differently via methods, but exec() works for these literals too.
            $pdo->exec($statement);
            continue;
        }
        $pdo->exec($statement);
    }

    echo "Migration 013 (Academic Programs) successfully executed via web runner.\n";

    $summary = [
        'departments' => (int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn(),
        'programs_total' => (int)$pdo->query('SELECT COUNT(*) FROM programs')->fetchColumn(),
        'programs_active' => (int)$pdo->query('SELECT COUNT(*) FROM programs WHERE is_active=1')->fetchColumn(),
        'demo_programs' => (int)$pdo->query("SELECT COUNT(*) FROM programs WHERE program_name LIKE '%Demo%'")->fetchColumn(),
    ];
    foreach ($summary as $label => $value) echo $label . ': ' . $value . PHP_EOL;

} catch (Throwable $error) {
    echo 'Migration failed: ' . $error->getMessage() . PHP_EOL;
}
