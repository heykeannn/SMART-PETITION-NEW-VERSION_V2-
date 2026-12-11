<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/paymongo.php';
require_once dirname(__DIR__).'/app/group_accounting.php';
[$script, $eventFile, $barrierFile] = $argv + [null, null, null];
if (! $eventFile || ! $barrierFile || PHP_SAPI !== 'cli') {
    exit(2);
}
$payload = json_decode((string) file_get_contents($eventFile), true);
if (! is_array($payload) || ! isset($payload['raw'], $payload['signature'])) {
    exit(3);
}
echo "ready\n";
flush();
$deadline = microtime(true) + 10;
while (! is_file($barrierFile) && microtime(true) < $deadline) {
    usleep(1000);
}
if (! is_file($barrierFile)) {
    exit(4);
}
try {
    $result = paymongo_process_webhook((string) $payload['raw'], (string) $payload['signature']);
    echo (string) ($result['status'] ?? 'missing_status')."\n";
} catch (Throwable $error) {
    error_log('Phase 2.1 webhook worker failed: '.get_class($error).' '.$error->getMessage());
    echo "error\n";
    exit(5);
}
