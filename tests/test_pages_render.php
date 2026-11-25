<?php
declare(strict_types=1);

// Test rendering index.php, student_login.php, employee_login.php
$pages = [
    'index.php',
    'employee/employee_login.php',
    'student/student_login.php'
];

foreach ($pages as $page) {
    $cmd = 'C:\\xampp\\php\\php.exe -d display_errors=1 ' . escapeshellarg(dirname(__DIR__) . '/' . $page);
    exec($cmd, $output, $returnCode);
    if ($returnCode === 0) {
        echo "[PASS] Successfully rendered {$page} (Exit code: 0)" . PHP_EOL;
    } else {
        echo "[FAIL] Failed rendering {$page} (Exit code: {$returnCode})" . PHP_EOL;
        echo implode(PHP_EOL, $output) . PHP_EOL;
        exit(1);
    }
    $output = [];
}
echo "All tested pages rendered successfully." . PHP_EOL;

