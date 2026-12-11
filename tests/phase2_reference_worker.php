<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/petition_batches.php';

$year = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
if (!$year) { fwrite(STDERR, "Reference year is required.\n"); exit(1); }
try {
    echo next_petition_group_reference((int)$year);
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error) . ': ' . $error->getMessage() . "\n");
    exit(1);
}
