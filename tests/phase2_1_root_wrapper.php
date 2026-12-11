<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// This compatibility wrapper provisions nothing and holds no database credentials.
// The child runner validates absence/identity, provisions with local admin only,
// and uses a distinct restricted runtime account for application operations.
$testDb = 'evsu_phase22_disposable_' . bin2hex(random_bytes(6));
if (!preg_match('/^evsu_phase22_disposable_[a-f0-9]{12}$/D', $testDb) || $testDb === 'evsu_petition_system') {
    throw new RuntimeException('Generated test database identity did not pass validation.');
}
putenv('TEST_DB=' . $testDb);
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/phase2_1_final_test.php');
passthru($command, $exitCode);
exit($exitCode);
