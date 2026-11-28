<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

try {
    $exists = (int)query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='system_settings'")->fetchColumn();
    if ($exists === 1) {
        echo "System settings migration already applied.\n";
        exit;
    }
    $sql = file_get_contents(dirname(__DIR__) . '/assets/database/migrations/010_system_configuration_settings.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') db()->exec($statement);
    echo "System settings migration applied.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration stopped: ' . $error->getMessage() . "\n");
    exit(1);
}
