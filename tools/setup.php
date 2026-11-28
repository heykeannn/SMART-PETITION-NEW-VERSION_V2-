<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/database_schema.php';
try {
    if (($argv[1] ?? '') === 'key') { echo bin2hex(random_bytes(32)) . PHP_EOL; exit; }
    if (($argv[1] ?? '') === 'check') {
        app_key();
        $required = ['schema_versions', 'departments', 'programs', 'users', 'students', 'employees', 'student_otps', 'auth_rate_limits', 'audit_logs'];
        $tables = query('SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
        $missing = array_diff($required, $tables);
        if ($missing) throw new RuntimeException('Missing login tables: ' . implode(', ', $missing));
        validate_database_schema(db());
        echo 'Database connected: ' . env('DB_DATABASE', 'evsu_petition_system') . PHP_EOL;
        echo 'Student and employee login tables are ready.' . PHP_EOL;
        foreach (query('SELECT role, COUNT(*) AS total FROM users GROUP BY role ORDER BY role')->fetchAll() as $row) {
            echo $row['role'] . ': ' . $row['total'] . ' account(s)' . PHP_EOL;
        }
        echo 'Student email domains: ' . (env('STUDENT_EMAIL_DOMAINS') ?: 'NOT CONFIGURED') . PHP_EOL;
        echo 'OTP sender: ' . (env('SMTP_HOST') !== '' && filter_var(env('SMTP_FROM_EMAIL'), FILTER_VALIDATE_EMAIL) ? 'configured; delivery not tested' : 'NOT CONFIGURED') . PHP_EOL;
        exit;
    }
    if (($argv[1] ?? '') !== 'install') throw new RuntimeException('Usage: php tools/setup.php key|install|check');
    $name = env('DB_DATABASE', 'evsu_petition_system');
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name) || env('DB_USERNAME') === '') throw new RuntimeException('Configure DB_DATABASE and DB_USERNAME.');
    $pdo = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';charset=utf8mb4', env('DB_USERNAME'), env('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=?');
    $check->execute([$name]);
    if ((int)$check->fetchColumn() !== 0) throw new RuntimeException('Refusing to change a nonempty database. Back up and review docs/SETUP.md first.');
    $sql = str_replace('evsu_petition_system', $name, file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') $pdo->exec($statement);
    echo "Installed schema in {$name}. No accounts or sample data were inserted.\n";
} catch (Throwable $error) { fwrite(STDERR, 'Setup failed: ' . $error->getMessage() . PHP_EOL); exit(1); }
