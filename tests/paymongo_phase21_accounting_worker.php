<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/group_accounting.php';
[$script, $userId, $assessmentId] = $argv + [null, null, null];
if (! $userId || ! $assessmentId || PHP_SAPI !== 'cli') {
    exit(2);
}
$_SESSION = ['user_id' => (int) $userId, 'auth_version' => 1, 'last_seen' => time()];
echo "ready\n";
flush();
try {
    record_assessment_payment((int) $assessmentId, '1.00', 'PM21-OR-RACE');
    echo "unexpectedly_recorded\n";
} catch (DomainException $error) {
    echo str_contains($error->getMessage(), 'PayMongo checkout is still unresolved') ? "blocked\n" : "unexpected_domain_error\n";
} catch (Throwable $error) {
    error_log('Phase 2.1 Accounting worker failed: '.get_class($error).' '.$error->getMessage());
    echo "error\n";
    exit(5);
}
