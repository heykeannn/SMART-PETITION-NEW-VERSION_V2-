<?php
declare(strict_types=1);

/**
 * Safe one-time migration: adds must_change_password column to users.
 * Requires a database user with ALTER TABLE privilege.
 * Pass credentials via environment variables — do not hardcode.
 *
 * Usage:
 *   $env:MIGRATE_DB_USERNAME = 'root'
 *   $env:MIGRATE_DB_PASSWORD = ''
 *   C:\xampp\php\php.exe tools/migrate_must_change_password.php
 *   Remove-Item Env:MIGRATE_DB_USERNAME, Env:MIGRATE_DB_PASSWORD
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

$migrateUser = env('MIGRATE_DB_USERNAME');
$migratePass = env('MIGRATE_DB_PASSWORD');

if ($migrateUser === '') {
    fwrite(STDERR, "Set MIGRATE_DB_USERNAME (and optionally MIGRATE_DB_PASSWORD) before running." . PHP_EOL);
    fwrite(STDERR, "Example:" . PHP_EOL);
    fwrite(STDERR, "  \$env:MIGRATE_DB_USERNAME = 'root'" . PHP_EOL);
    fwrite(STDERR, "  \$env:MIGRATE_DB_PASSWORD = ''" . PHP_EOL);
    fwrite(STDERR, "  C:\\xampp\\php\\php.exe tools/migrate_must_change_password.php" . PHP_EOL);
    exit(1);
}

// Connect with migration credentials (needs ALTER TABLE privilege)
$migratePdo = new PDO(
    'mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306')
    . ';dbname=' . env('DB_DATABASE', 'evsu_petition_system') . ';charset=utf8mb4',
    $migrateUser,
    $migratePass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);

// Check column via the app read connection (no extra privilege needed)
$colExists = (bool) query(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'users'
       AND COLUMN_NAME  = 'must_change_password'"
)->fetchColumn();

if (!$colExists) {
    $migratePdo->exec(
        "ALTER TABLE users
         ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0
         AFTER auth_version"
    );
    echo "[MIGRATED] Added 'must_change_password' column to users table." . PHP_EOL;
    echo "           Default value = 0 (FALSE) for all existing rows." . PHP_EOL;
    echo "           Existing accounts are unaffected and do not need to change passwords." . PHP_EOL;
} else {
    echo "[SKIPPED]  'must_change_password' column already exists. No change made." . PHP_EOL;
}

// Verify via app connection
$check = query(
    "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'users'
       AND COLUMN_NAME  = 'must_change_password'"
)->fetch();

echo "[VERIFIED] Column: " . $check['COLUMN_NAME']
   . "  Type: " . $check['COLUMN_TYPE']
   . "  Nullable: " . $check['IS_NULLABLE']
   . "  Default: " . ($check['COLUMN_DEFAULT'] ?? 'NULL') . PHP_EOL;
unset($migratePdo, $migrateUser, $migratePass);
