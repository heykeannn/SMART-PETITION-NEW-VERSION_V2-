<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
try {
    $username = env('MIGRATE_DB_USERNAME');
    if ($username === '') throw new RuntimeException('Set MIGRATE_DB_USERNAME and MIGRATE_DB_PASSWORD to an account with ALTER privilege.');
    $pdo = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306') . ';dbname=' . env('DB_DATABASE', 'evsu_petition_system') . ';charset=utf8mb4', $username, env('MIGRATE_DB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__) . '/assets/database/migrations/014_student_middle_name_support.sql'));
    $pdo->exec($sql);
    echo "Student middle name migration installed. Existing student data preserved.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
