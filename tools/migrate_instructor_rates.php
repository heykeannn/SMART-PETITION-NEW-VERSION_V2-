<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

function migration_fail(string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
function migration_statements(): array {
    $path = dirname(__DIR__) . '/assets/database/migrations/016_accounting_instructor_rates.sql';
    $sql = preg_replace('/^--.*$/m', '', (string)file_get_contents($path));
    return array_values(array_filter(array_map('trim', explode(';', $sql)), static fn(string $s): bool => $s !== ''));
}
function elevated_connection(): PDO {
    $username = env('MIGRATE_DB_USERNAME');
    if ($username === '') migration_fail('Set MIGRATE_DB_USERNAME and MIGRATE_DB_PASSWORD for an account with ALTER privilege. Do not change the application DB account.');
    try {
        return new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';dbname=' . env('DB_DATABASE', 'evsu_petition_system') . ';charset=utf8mb4',
            $username, env('MIGRATE_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    } catch (Throwable $error) {
        migration_fail('Elevated database connection failed. Verify the one-time migration credentials.');
    }
}
function hourly_rate_column(PDO $pdo): ?array {
    $column = $pdo->query("SELECT IS_NULLABLE,COLUMN_DEFAULT,COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='faculty_profiles' AND COLUMN_NAME='hourly_rate'")->fetch() ?: null;
    // MariaDB reports a NULL default as the literal string "NULL" in information_schema.
    if ($column && $column['COLUMN_DEFAULT'] === 'NULL') $column['COLUMN_DEFAULT'] = null;
    return $column;
}
function backup_database(PDO $pdo, string $username): string {
    $dump = env('MYSQLDUMP_PATH', 'C:\\xampp\\mysql\\bin\\mysqldump.exe');
    if (!is_file($dump)) migration_fail('mysqldump.exe was not found. Set MYSQLDUMP_PATH to its absolute path.');
    $directory = env('MIGRATE_BACKUP_DIR', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'evsu-migration-backups');
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) migration_fail('Unable to create a private backup directory.');
    $database = env('DB_DATABASE', 'evsu_petition_system');
    $file = rtrim($directory, '\\/') . DIRECTORY_SEPARATOR . $database . '-pre-016-' . gmdate('YmdHis') . '.sql';
    $command = escapeshellarg($dump)
        . ' --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4'
        . ' --user=' . escapeshellarg($username) . ' --result-file=' . escapeshellarg($file) . ' ' . escapeshellarg($database);
    $environment = getenv() ?: [];
    // Pass the password through the process environment, never through the command line or logs.
    $environment['MYSQL_PWD'] = env('MIGRATE_DB_PASSWORD');
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
    if (!is_resource($process)) migration_fail('Unable to start mysqldump for the pre-migration backup.');
    $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || !is_file($file) || filesize($file) === 0) {
        migration_fail('Pre-migration backup failed; no schema changes were made. ' . mb_substr(trim($stderr), 0, 300));
    }
    return $file;
}

try {
    $pdo = elevated_connection();
    $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
    if (!preg_match('/^(\d+)\.(\d+)/D', $version, $parts) || (int)$parts[1] < 10 || ((int)$parts[1] === 10 && (int)$parts[2] < 4)) {
        migration_fail('Unsupported database version: ' . $version . '. This migration targets MariaDB 10.4+ / MySQL 8.0.16+.');
    }
    echo 'Database version: ' . $version . PHP_EOL;

    $column = hourly_rate_column($pdo);
    $needsAlter = !$column || $column['IS_NULLABLE'] !== 'YES' || $column['COLUMN_DEFAULT'] !== null;
    $hasVersion = (bool)$pdo->query('SELECT 1 FROM schema_versions WHERE version=16')->fetchColumn();
    $department = $pdo->query('SELECT department_name FROM departments WHERE department_id=1')->fetchColumn();
    $oldNameCount = (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE department_name='Demo Computing Department'")->fetchColumn();
    $newNameCount = (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE department_name='Computer Department'")->fetchColumn();
    if ($oldNameCount > 1 || $newNameCount > 1 || ($oldNameCount > 0 && $newNameCount > 0)) {
        migration_fail('Conflicting department names exist; reconcile them manually before running this migration. No changes made.');
    }
    if ($department === 'Demo Computing Department') {
        $needsDepartmentUpdate = true;
    } elseif ($department === 'Computer Department' && $oldNameCount === 0) {
        $needsDepartmentUpdate = false;
    } else {
        migration_fail('Department ID 1 is not the expected Computer/Demo Computing Department. No changes made.');
    }

    if (!$needsAlter && !$needsDepartmentUpdate && $hasVersion) {
        echo "Migration 016 is already installed; no changes made.\n";
        exit(0);
    }

    $before = [
        'faculty_count' => (int)$pdo->query('SELECT COUNT(*) FROM faculty_profiles')->fetchColumn(),
        'department_count' => (int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn(),
        'rates' => $pdo->query('SELECT faculty_id,hourly_rate FROM faculty_profiles ORDER BY faculty_id')->fetchAll(),
    ];
    $backup = backup_database($pdo, env('MIGRATE_DB_USERNAME'));
    echo 'Pre-migration backup created: ' . $backup . PHP_EOL;

    foreach (migration_statements() as $statement) {
        if (str_starts_with($statement, 'ALTER TABLE faculty_profiles MODIFY hourly_rate') && $needsAlter) {
            $pdo->exec($statement);
            echo "Updated faculty_profiles.hourly_rate to allow NULL.\n";
        } elseif (str_starts_with($statement, "UPDATE departments SET department_name='Computer Department'") && $needsDepartmentUpdate) {
            $pdo->exec($statement);
            echo "Renamed department ID 1 to Computer Department.\n";
        } elseif (str_starts_with($statement, 'INSERT IGNORE INTO schema_versions')) {
            $pdo->exec($statement);
        }
    }

    $column = hourly_rate_column($pdo);
    $after = [
        'faculty_count' => (int)$pdo->query('SELECT COUNT(*) FROM faculty_profiles')->fetchColumn(),
        'department_count' => (int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn(),
        'rates' => $pdo->query('SELECT faculty_id,hourly_rate FROM faculty_profiles ORDER BY faculty_id')->fetchAll(),
    ];
    $installed = (bool)$pdo->query('SELECT 1 FROM schema_versions WHERE version=16')->fetchColumn();
    $name = $pdo->query('SELECT department_name FROM departments WHERE department_id=1')->fetchColumn();
    if ($column['IS_NULLABLE'] !== 'YES' || $column['COLUMN_DEFAULT'] !== null || !$installed
        || $name !== 'Computer Department' || $before != $after) {
        migration_fail('Migration verification failed. The backup is available; review the partial state before resuming.');
    }
    echo "Migration 016 verified. NULL means not configured; 0.00 remains an explicit rate. Instructor records and relationships preserved.\n";
} catch (Throwable $error) {
    migration_fail('Migration failed: ' . $error->getMessage());
}
