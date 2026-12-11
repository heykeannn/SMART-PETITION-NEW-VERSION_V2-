<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/app/config.php';

// Helper script to create test database with root credentials, then run Phase 2.1 tests
$testDb = 'evsu_phase21_final_acceptance_' . bin2hex(random_bytes(5));
$appUser = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
$appHost = env('DB_HOST', '127.0.0.1');

// Use root for database creation and granting
$rootServer = new PDO('mysql:host=' . $appHost . ';port=3306;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootServer->exec('DROP DATABASE IF EXISTS ' . $testDb);
$rootServer->exec('CREATE DATABASE ' . $testDb);
$rootServer->exec('GRANT ALL PRIVILEGES ON ' . $testDb . '.* TO \'' . $appUser . '\'@\'' . $appHost . '\'');
$rootServer->exec('FLUSH PRIVILEGES');
echo "Created test database: $testDb\n";

// Set environment for the test
putenv('DB_DATABASE=' . $testDb);

// Now run the instructor rates test
$testOutput = [];
$testExitCode = 0;
$testOutput = shell_exec('php ' . __DIR__ . '/test_instructor_rates.php 2>&1');
echo $testOutput;
$testExitCode = $testOutput === false ? 1 : (strpos($testOutput, 'FAIL') !== false ? 1 : 0);

// Cleanup
$rootServer->exec('DROP DATABASE IF EXISTS ' . $testDb);
echo "Dropped test database: $testDb\n";

exit($testExitCode);
