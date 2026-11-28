<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/database_schema.php';
// Deliberately requires an explicit target. Never changes .env or app credentials.
try {
    $target = $argv[1] ?? '';
    if (!preg_match('/^evsu_[a-zA-Z0-9_]+$/D', $target)) throw new RuntimeException('Usage: php tools/migrate_database.php evsu_database_name');
    $username = env('MIGRATE_DB_USERNAME');
    if ($username === '') throw new RuntimeException('Set MIGRATE_DB_USERNAME and MIGRATE_DB_PASSWORD.');
    $pdo = new PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';dbname='.$target.';charset=utf8mb4',
        $username, env('MIGRATE_DB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    if ((int)$pdo->query("SELECT GET_LOCK('evsu_schema_migration', 0)")->fetchColumn() !== 1) throw new RuntimeException('Another migration is running.');
    // Later additive repair versions do not replace the version-3 baseline.
    $version = (int)$pdo->query('SELECT MAX(version) FROM schema_versions WHERE version<=3')->fetchColumn();
    if ($version === DATABASE_SCHEMA_VERSION) { validate_database_schema($pdo); echo "Already at version 3; structure checked.\n"; exit; }
    if ($version !== 2) throw new RuntimeException('Expected canonical version 2. Stop and review the migration path.');
    // Reject the old load-column variant instead of silently overwriting it.
    $cols = $pdo->query('SHOW COLUMNS FROM faculty_profiles')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('external_load_count', $cols, true)) throw new RuntimeException('Unexpected faculty profile structure; migration stopped.');
    $sql = file_get_contents(dirname(__DIR__).'/assets/database/migrations/003_schema_reconciliation.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') $pdo->exec($statement);
    validate_database_schema($pdo, false);
    $pdo->exec('INSERT INTO schema_versions (version) VALUES (3)');
    validate_database_schema($pdo);
    echo "Migrated {$target} to version 3. Existing records and credentials retained.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration stopped: '.$error->getMessage()."\nDDL may have committed; inspect before retrying.\n"); exit(1);
}
