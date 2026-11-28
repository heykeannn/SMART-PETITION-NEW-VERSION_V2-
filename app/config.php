<?php
declare(strict_types=1);

// Minimal dotenv reader: literal values, optional matching quotes, no interpolation.
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key); $value = trim($value);
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) continue;
        if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        }
        if (getenv($key) === false) putenv($key . '=' . $value);
    }
}
function env(string $key, string $default = ''): string {
    $value = getenv($key);
    return $value === false ? $default : $value;
}
function app_key(): string {
    $key = env('APP_KEY');
    if (strlen($key) < 32) throw new RuntimeException('APP_KEY must be configured.');
    return $key;
}
function base_path(): string {
    return rtrim((string) parse_url(env('APP_URL'), PHP_URL_PATH), '/');
}
function url(string $path): string { return base_path() . '/' . ltrim($path, '/'); }
function asset_url(string $path): string {
    $relative = '/' . ltrim($path, '/');
    $absolute = dirname(__DIR__) . $relative;
    $version = is_file($absolute) ? (int) filemtime($absolute) : 0;
    return url($relative) . ($version > 0 ? '?v=' . $version : '');
}
function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $path): never { header('Location: ' . url($path), true, 303); exit; }
function db(bool $reset = false): PDO {
    static $pdo;
    if ($reset) {
        $pdo = null;
    }
    if (!$pdo) {
        $host = env('DB_HOST', '127.0.0.1');
        $port = env('DB_PORT', '3306');
        $database = env('DB_DATABASE', 'evsu_petition_system');
        $username = env('DB_USERNAME');
        $password = env('DB_PASSWORD');

        if ($username === '') {
            throw new RuntimeException('Database configuration is incomplete: DB_USERNAME is not set.');
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $pdo = new PDO($dsn, $username, $password, $options);
            $pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            // Log code without leaking credentials, connection string, or trace
            error_log('Database connection error: code=' . $e->getCode());
            throw new RuntimeException('Database connection failed. Please contact the system administrator.');
        }
    }
    return $pdo;
}
function query(string $sql, array $params = []): PDOStatement {
    $stmt = db()->prepare($sql); $stmt->execute($params); return $stmt;
}

/**
 * Phase 5.2 compatibility capabilities. The application can be deployed
 * before migrations 020/021, so optional academic identity objects must be
 * detected rather than referenced unconditionally.
 */
function academic_schema_capabilities(): array {
    static $capabilities;
    if ($capabilities !== null) return $capabilities;
    $table = static function (string $name): bool {
        return (bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$name])->fetchColumn();
    };
    $column = static function (string $tableName, string $name): bool {
        return (bool)query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$tableName, $name])->fetchColumn();
    };
    $capabilities = [
        'curriculum_subject_definitions' => $table('curriculum_subject_definitions'),
        'petition_groups_curriculum_subject_id' => $column('petition_groups', 'curriculum_subject_id'),
        'petitions_curriculum_subject_id' => $column('petitions', 'curriculum_subject_id'),
    ];
    return $capabilities;
}

/** Return safe subject identity expressions and the optional definition join. */
function academic_identity_sql(string $subjectAlias = 's', string $definitionAlias = 'v', ?string $identityAlias = null): array {
    $capabilities = academic_schema_capabilities();
    $identityAlias ??= $subjectAlias;
    $identityTable = $identityAlias === 'g' ? 'petition_groups' : ($identityAlias === 'p' ? 'petitions' : 'curriculum_subjects');
    $identityColumnAvailable = (bool)query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$identityTable, 'curriculum_subject_id'])->fetchColumn();
    $definitionJoin = $capabilities['curriculum_subject_definitions'] && $identityColumnAvailable
        ? " LEFT JOIN curriculum_subject_definitions {$definitionAlias} ON {$definitionAlias}.curriculum_subject_id={$identityAlias}.curriculum_subject_id"
        : '';
    return [
        'join' => $definitionJoin,
        'code' => $definitionJoin !== '' ? "COALESCE({$definitionAlias}.subject_code,{$subjectAlias}.subject_code)" : "{$subjectAlias}.subject_code",
        'title' => $definitionJoin !== '' ? "COALESCE({$definitionAlias}.subject_title,{$subjectAlias}.subject_name)" : "{$subjectAlias}.subject_name",
        'units' => $definitionJoin !== '' ? "COALESCE({$definitionAlias}.academic_units,{$subjectAlias}.units)" : "{$subjectAlias}.units",
        'group_curriculum_subject_id' => $capabilities['petition_groups_curriculum_subject_id'] ? 'g.curriculum_subject_id' : 'NULL',
        'petition_curriculum_subject_id' => $capabilities['petitions_curriculum_subject_id'] ? 'p.curriculum_subject_id' : 'NULL',
    ];
}
