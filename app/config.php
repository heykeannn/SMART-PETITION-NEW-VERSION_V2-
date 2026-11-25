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
