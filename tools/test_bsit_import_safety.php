<?php
declare(strict_types=1);

// Disposable isolated-database regression probe; never accepts the active DB.
$target = $argv[1] ?? '';
if (!preg_match('/^evsu_test_[a-z0-9_]+$/', $target)) {
    fwrite(STDERR, "An explicit isolated database name is required.\n");
    exit(2);
}
putenv('DB_DATABASE=' . $target);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';
if (query('SELECT DATABASE()')->fetchColumn() !== $target) {
    fwrite(STDERR, "Database target verification failed.\n");
    exit(2);
}

$csv = dirname(__DIR__) . '/assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv';
$rows = import_curriculum_csv_parse($csv);
$result = ['target'=>$target, 'official_rows'=>count($rows), 'official_errors'=>count(array_filter($rows, fn($r)=>!empty($r['errors'])))];
if (($argv[2] ?? '') === '--parse-only') {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
    exit;
}

$testCsv = static function (array $lines): string {
    $path = tempnam(sys_get_temp_dir(), 'bsit_import_');
    if ($path === false) throw new RuntimeException('Temporary CSV creation failed.');
    file_put_contents($path, implode("\n", $lines) . "\n");
    return $path;
};
$sourceLines = file($csv, FILE_IGNORE_NEW_LINES);
if (!$sourceLines || count($sourceLines) < 3) throw new RuntimeException('Official CSV is incomplete.');

$path = $testCsv([$sourceLines[0], $sourceLines[1], $sourceLines[1]]);
try {
    $parsed = import_curriculum_csv_parse($path);
    $result['duplicate_mapping_detected'] = in_array('Duplicate curriculum subject mapping in the CSV.', $parsed[1]['errors'], true);
} finally { unlink($path); }

$badStatus = str_getcsv($sourceLines[1]);
$badStatus[13] = 'INVALID_STATUS';
$path = tempnam(sys_get_temp_dir(), 'bsit_import_');
if ($path === false) throw new RuntimeException('Temporary CSV creation failed.');
$handle = fopen($path, 'wb');
fputcsv($handle, str_getcsv($sourceLines[0]));
fputcsv($handle, $badStatus);
fclose($handle);
try {
    $parsed = import_curriculum_csv_parse($path);
    $result['invalid_status_detected'] = in_array('Invalid prerequisite verification status.', $parsed[0]['errors'], true);
} finally { unlink($path); }

$path = $testCsv(['program_code,subject_code', 'BSIT,IT 113']);
try {
    try { import_curriculum_csv_parse($path); $result['missing_columns_rejected'] = false; }
    catch (DomainException) { $result['missing_columns_rejected'] = true; }
} finally { unlink($path); }

$counts = static function (): array {
    $tables = ['curriculums','subjects','subject_programs','curriculum_subjects','curriculum_subject_definitions','subject_prerequisites','audit_logs'];
    $out = [];
    foreach ($tables as $table) $out[$table] = (int)query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    return $out;
};
$digest = static function (): string {
    $tables = ['curriculums','subjects','subject_programs','curriculum_subjects','curriculum_subject_definitions','subject_prerequisites','audit_logs'];
    $content = [];
    foreach ($tables as $table) $content[$table] = query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll();
    return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
};
$before = $counts();
$beforeDigest = $digest();
$_SESSION = ['user_id'=>25, 'auth_version'=>1, 'last_seen'=>time()];
$invalidRows = $rows;
$invalidRows[count($invalidRows)-1]['prerequisite_subject_codes'] = 'NOT_A_CURRICULUM_SUBJECT';
try {
    import_curriculum_commit($invalidRows);
    $result['invalid_reference_rejected'] = false;
} catch (DomainException $e) {
    $result['invalid_reference_rejected'] = str_contains($e->getMessage(), 'not mapped to the same curriculum');
}
$result['counts_unchanged_after_failure'] = $before === $counts();
$result['row_contents_unchanged_after_failure'] = $beforeDigest === $digest();
$result['transaction_closed_after_failure'] = !db()->inTransaction();
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
if (in_array(false, array_filter($result, 'is_bool'), true)) exit(1);
