<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';

// Keep CLI test failures visible to automation instead of inheriting bootstrap's
// browser-oriented 503 handler (which otherwise exits with a success code).
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, 'Phase 5.4 test aborted: ' . get_class($error) . PHP_EOL);
    exit(1);
});

function gcash54_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}

function gcash54_receipt(string $path, string $reference): void {
    $image = imagecreatetruecolor(900, 1200);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    $ink = imagecolorallocate($image, 20, 20, 20);
    $blue = imagecolorallocate($image, 0, 90, 170);
    $gray = imagecolorallocate($image, 100, 100, 100);
    $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    $bold = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    imagettftext($image, 42, 0, 60, 100, $blue, $bold, 'GCash');
    imagettftext($image, 32, 0, 60, 170, $ink, $bold, 'Payment Receipt');
    imagettftext($image, 24, 0, 60, 280, $gray, $font, 'You sent');
    imagettftext($image, 44, 0, 60, 350, $ink, $bold, 'PHP 27,216.00');
    imagettftext($image, 24, 0, 60, 450, $gray, $font, 'To');
    imagettftext($image, 30, 0, 60, 500, $ink, $bold, 'EVSU Smart Petition');
    imagettftext($image, 24, 0, 60, 630, $gray, $font, 'Reference No.');
    imagettftext($image, 44, 0, 60, 700, $ink, $bold, $reference);
    imagettftext($image, 24, 0, 60, 800, $gray, $font, 'Date');
    imagettftext($image, 30, 0, 60, 850, $ink, $font, 'December 9, 2026 10:30 PM');
    imagettftext($image, 24, 0, 60, 950, $gray, $font, 'Status');
    imagettftext($image, 30, 0, 60, 1000, $ink, $bold, 'Completed');
    imagettftext($image, 20, 0, 60, 1140, $gray, $font, 'Synthetic demo receipt - not a real transaction');
    if (!imagepng($image, $path)) throw new RuntimeException('Could not create synthetic receipt.');
    imagedestroy($image);
}

function gcash54_session_file(string $directory, string $sessionId, int $userId, int $authVersion, string $csrf): void {
    $data = 'user_id|i:' . $userId . ';auth_version|i:' . $authVersion
        . ';last_seen|i:' . time() . ';csrf|s:64:"' . $csrf . '";';
    if (file_put_contents($directory . '/sess_' . $sessionId, $data) === false) throw new RuntimeException('Could not create test session.');
}

function gcash54_request(string $url, array $fields, string $sessionId = ''): array {
    $curl = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 60,
    ];
    if ($sessionId !== '') $options[CURLOPT_COOKIE] = 'EVSUPETITION=' . $sessionId;
    curl_setopt_array($curl, $options);
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    return [$status, json_decode((string)$body, true), (string)$body];
}

function gcash54_post(string $url, array $fields, string $sessionId): array {
    return gcash54_request($url, $fields + ['csrf' => $GLOBALS['csrfBySession'][$sessionId] ?? ''], $sessionId);
}

function gcash54_multi_submit(string $endpoint, array $requests): array {
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $index => $request) {
        $curl = curl_init($endpoint);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $request['fields'],
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_COOKIE => 'EVSUPETITION=' . $request['session'],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 60,
        ]);
        curl_multi_add_handle($multi, $curl);
        $handles[$index] = $curl;
    }
    do {
        $state = curl_multi_exec($multi, $running);
        if ($running) curl_multi_select($multi, 1.0);
    } while ($running && $state === CURLM_OK);
    $results = [];
    foreach ($handles as $index => $curl) {
        $results[$index] = [
            (int)curl_getinfo($curl, CURLINFO_HTTP_CODE),
            json_decode((string)curl_multi_getcontent($curl), true),
        ];
        curl_multi_remove_handle($multi, $curl);
        curl_close($curl);
    }
    curl_multi_close($multi);
    return $results;
}

function gcash54_get(string $url, string $sessionId): array {
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIE => 'EVSUPETITION=' . $sessionId,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADER => true,
    ]);
    $response = (string)curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $contentType = (string)curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    curl_close($curl);
    return [$status, substr($response, $headerSize), $contentType];
}

function gcash54_receipt_files(string $uploadDir): int {
    $root = $uploadDir . '/gcash-receipts';
    if (!is_dir($root)) return 0;
    $count = 0;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) if ($file->isFile()) $count++;
    return $count;
}

function gcash54_mysql(string $sql): void {
    $database = (string)env('DB_DATABASE', 'evsu_petition_system');
    exec('mysql -uroot ' . escapeshellarg($database) . ' -e ' . escapeshellarg($sql) . ' 2>/dev/null', $output, $code);
    if ($code !== 0) throw new RuntimeException('Local MySQL administrative helper failed.');
}

function gcash54_token(int $studentId, int $assessmentId, string $reference, string $sha256, int $expires): string {
    $payload = ['v' => 1, 'sid' => $studentId, 'aid' => $assessmentId, 'ref' => $reference, 'rh' => $sha256, 'exp' => $expires];
    $encoded = rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    return $encoded . '.' . hash_hmac('sha256', $encoded, app_key());
}

$root = dirname(__DIR__);
$pdo = db();
$uploadDir = rtrim((string)env('UPLOAD_DIR'), '/');
$tempDir = sys_get_temp_dir() . '/gcash-phase54-' . bin2hex(random_bytes(6));
$sessionDir = $tempDir . '/sessions';
if (!mkdir($sessionDir, 0700, true)) throw new RuntimeException('Could not create test temp directory.');
$server = null;
$serverPipes = [];
$insertedSettings = false;
$createdPaymentIds = [];
$createdPaths = [];
$demoPaymentId = null;
$paymentsAutoIncrement = null;
$failureTrigger = 'phase54_fail_' . bin2hex(random_bytes(6));
$studentId = 0;
$sessionA = 'p54a' . bin2hex(random_bytes(6));
$sessionB = 'p54b' . bin2hex(random_bytes(6));
$sessionC = 'p54c' . bin2hex(random_bytes(6));
$GLOBALS['csrfBySession'] = [];

foreach ([$sessionA, $sessionB, $sessionC] as $id) $GLOBALS['csrfBySession'][$id] = bin2hex(random_bytes(32));

try {
    $student = query("SELECT p.student_id,u.user_id,u.auth_version,a.assessment_id
        FROM fee_assessments a
        JOIN petitions p ON p.petition_id=a.petition_id
        JOIN students s ON s.student_id=p.student_id
        JOIN users u ON u.user_id=s.user_id
        JOIN petition_groups g ON g.group_id=p.group_id
        WHERE a.status='issued' AND g.status<>'cancelled'
          AND a.amount > COALESCE((SELECT SUM(pay.amount) FROM payments pay
              WHERE pay.assessment_id=a.assessment_id AND pay.status='paid' AND pay.verified_at IS NOT NULL),0)
          AND NOT EXISTS (SELECT 1 FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status IN ('pending','processing'))
        ORDER BY a.assessment_id LIMIT 1")->fetch();
    gcash54_check((bool)$student, 'demo student with an unpaid assessment is available');
    $studentId = (int)$student['student_id'];
    $userId = (int)$student['user_id'];
    $assessmentId = (int)$student['assessment_id'];

    $other = query("SELECT a.assessment_id,u.user_id,u.auth_version FROM fee_assessments a
        JOIN petitions p ON p.petition_id=a.petition_id JOIN students s ON s.student_id=p.student_id
        JOIN users u ON u.user_id=s.user_id
        WHERE p.student_id<>? AND a.status='issued' ORDER BY a.assessment_id LIMIT 1", [$studentId])->fetch();
    gcash54_check((bool)$other, 'another student assessment is available for access control');

    $payable = query("SELECT a.amount FROM fee_assessments a WHERE a.assessment_id=?", [$assessmentId])->fetchColumn();
    gcash54_check($payable !== false, 'assessment payable amount is readable');

    if (!gcash_payment_settings()) {
        $qr = imagecreatetruecolor(240, 240);
        imagefill($qr, 0, 0, imagecolorallocate($qr, 255, 255, 255));
        imagestring($qr, 5, 52, 112, 'DEMO QR ONLY', imagecolorallocate($qr, 0, 0, 0));
        ob_start();
        imagepng($qr);
        $png = ob_get_clean();
        imagedestroy($qr);
        $adminId = (int)query("SELECT user_id FROM users WHERE role='superadmin' AND is_active=1 LIMIT 1")->fetchColumn();
        $stmt = $pdo->prepare('INSERT INTO gcash_payment_settings (id,account_number,qr_png,updated_by) VALUES (1,?,?,?)');
        $stmt->bindValue(1, '09123456789');
        $stmt->bindValue(2, $png, PDO::PARAM_LOB);
        $stmt->bindValue(3, $adminId, PDO::PARAM_INT);
        $stmt->execute();
        $insertedSettings = true;
    }

    foreach ([$sessionA, $sessionB] as $id) gcash54_session_file($sessionDir, $id, $userId, (int)$student['auth_version'], $GLOBALS['csrfBySession'][$id]);
    gcash54_session_file($sessionDir, $sessionC, (int)$other['user_id'], (int)$other['auth_version'], $GLOBALS['csrfBySession'][$sessionC]);

    $probe = stream_socket_server('tcp://127.0.0.1:0', $probeError, $probeMessage);
    if (!$probe) throw new RuntimeException('Could not reserve a test port.');
    $port = (int)substr((string)stream_socket_get_name($probe, false), strrpos((string)stream_socket_get_name($probe, false), ':') + 1);
    fclose($probe);
    $log = $tempDir . '/server.log';
    $env = getenv();
    $env['APP_URL'] = 'http://127.0.0.1:' . $port;
    $env['SESSION_SECURE'] = '0';
    $env['PHP_CLI_SERVER_WORKERS'] = '4';
    $server = proc_open(['/usr/bin/setsid', PHP_BINARY, '-d', 'session.save_path=' . $sessionDir, '-S', '127.0.0.1:' . $port, 'tools/dev_router.php'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'w']], $serverPipes, $root, $env);
    if (!is_resource($server)) throw new RuntimeException('Could not start test server.');
    $serverPid = (int)(proc_get_status($server)['pid'] ?? 0);
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($socket) { fclose($socket); $ready = true; break; }
        usleep(50000);
    }
    gcash54_check($ready, 'local test HTTP server started');
    $base = 'http://127.0.0.1:' . $port;
    $endpoint = $base . '/student/gcash_validate_payment.php';

    $refA = '0001234567890';
    $refB = '0001112223334';
    $refC = '0009998887776';
    $refD = '0007778889990';
    $refE = '0005554443332';
    $receiptA = $tempDir . '/a.png';
    $receiptB = $tempDir . '/b.png';
    $receiptC = $tempDir . '/c.png';
    $receiptD = $tempDir . '/d.png';
    $receiptE = $tempDir . '/e.png';
    foreach ([[$receiptA, $refA], [$receiptB, $refB], [$receiptC, $refC], [$receiptD, $refD], [$receiptE, $refE]] as [$path, $ref]) gcash54_receipt($path, $ref);
    $invalid = $tempDir . '/invalid.png';
    file_put_contents($invalid, 'this is not an image');
    $upload = static fn(string $path, string $mime = 'image/png'): CURLFile => new CURLFile($path, $mime, basename($path));
    $filesBefore = gcash54_receipt_files($uploadDir);
    $paymentsAutoIncrement = (int)query("SELECT AUTO_INCREMENT FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='payments'")->fetchColumn();

    [$status, $body] = gcash54_post($endpoint, ['action' => 'validate', 'assessment_id' => $assessmentId,
        'reference' => $refA, 'receipt' => $upload($receiptB)], $sessionA);
    gcash54_check($status === 422 && ($body['status'] ?? '') === 'reference_mismatch', 'mismatched reference is rejected');
    gcash54_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND provider='gcash'", [$assessmentId])->fetchColumn() === 0, 'mismatch stored no payment');

    [$status, $body] = gcash54_post($endpoint, ['action' => 'validate', 'assessment_id' => $assessmentId,
        'reference' => $refA, 'receipt' => $upload($invalid)], $sessionA);
    gcash54_check($status === 422 && ($body['status'] ?? '') === 'invalid_receipt', 'invalid receipt upload is rejected');

    [$status, $body] = gcash54_post($endpoint, ['action' => 'validate', 'assessment_id' => (int)$other['assessment_id'],
        'reference' => $refA, 'receipt' => $upload($receiptA)], $sessionA);
    gcash54_check($status === 404, 'another student assessment is denied');

    [$status, $body] = gcash54_post($endpoint, ['action' => 'submit', 'assessment_id' => $assessmentId,
        'reference' => $refA, 'token' => 'forged.token', 'receipt' => $upload($receiptA)], $sessionA);
    gcash54_check($status === 422 && ($body['status'] ?? '') === 'invalid_validation', 'forged token is rejected');

    $shaE = (string)hash_file('sha256', $receiptE);
    [$status, $body] = gcash54_post($endpoint, ['action' => 'submit', 'assessment_id' => $assessmentId,
        'reference' => $refE, 'token' => gcash54_token($studentId, $assessmentId, $refE, $shaE, time() - 60),
        'receipt' => $upload($receiptE)], $sessionA);
    gcash54_check($status === 422 && ($body['status'] ?? '') === 'invalid_validation', 'expired token is rejected');

    [$status, $body] = gcash54_post($endpoint, ['action' => 'validate', 'assessment_id' => $assessmentId,
        'reference' => $refC, 'receipt' => $upload($receiptC)], $sessionA);
    gcash54_check($status === 200 && !empty($body['token']), 'receipt C validated before duplicate injection');
    $tokenC = (string)$body['token'];
    query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,receipt_reference,idempotency_key,status)
        VALUES (?,1.00,'PHP','demo54_duplicate',?,?,?,'pending')",
        [(int)$other['assessment_id'], $refC, $refC, 'phase54-demo-' . bin2hex(random_bytes(6))]);
    $demoPaymentId = (int)$pdo->lastInsertId();
    [$status, $body] = gcash54_post($endpoint, ['action' => 'submit', 'assessment_id' => $assessmentId,
        'reference' => $refC, 'token' => $tokenC, 'receipt' => $upload($receiptC)], $sessionA);
    gcash54_check($status === 409 && ($body['status'] ?? '') === 'reference_used', 'duplicate reference is rejected inside submit');
    gcash54_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND provider='gcash'", [$assessmentId])->fetchColumn() === 0, 'duplicate reference stored nothing');

    [$status, $body] = gcash54_post($endpoint, ['action' => 'validate', 'assessment_id' => $assessmentId,
        'reference' => $refD, 'receipt' => $upload($receiptD)], $sessionA);
    gcash54_check($status === 200 && !empty($body['token']), 'rollback receipt validated');
    $tokenD = (string)$body['token'];
    gcash54_mysql("CREATE TRIGGER {$failureTrigger} BEFORE INSERT ON payments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Phase 5.4 forced failure'");
    try {
        [$status, $body] = gcash54_post($endpoint, ['action' => 'submit', 'assessment_id' => $assessmentId,
            'reference' => $refD, 'token' => $tokenD, 'receipt' => $upload($receiptD)], $sessionA);
    } finally {
        gcash54_mysql('DROP TRIGGER IF EXISTS ' . $failureTrigger);
    }    gcash54_check($status === 503, 'forced database failure returns a failure response');
    gcash54_check((int)query("SELECT COUNT(*) FROM payments WHERE provider_transaction_id=?", [$refD])->fetchColumn() === 0, 'failed insert rolled back the payment row');
    gcash54_check(gcash54_receipt_files($uploadDir) === $filesBefore, 'failed insert removed the moved receipt file');

    [$status, $body] = gcash54_post($endpoint, ['action' => 'validate', 'assessment_id' => $assessmentId,
        'reference' => $refA, 'receipt' => $upload($receiptA)], $sessionA);
    gcash54_check($status === 200 && !empty($body['token']), 'valid receipt is validated');
    $tokenA = (string)$body['token'];
    $submitFields = ['action' => 'submit', 'assessment_id' => $assessmentId, 'reference' => $refA,
        'token' => $tokenA, 'receipt' => $upload($receiptA)];

    $simultaneous = gcash54_multi_submit($endpoint, [
        ['session' => $sessionA, 'fields' => ['action' => 'submit', 'assessment_id' => $assessmentId, 'reference' => $refA,
            'token' => $tokenA, 'receipt' => $upload($receiptA), 'csrf' => $GLOBALS['csrfBySession'][$sessionA]]],
        ['session' => $sessionB, 'fields' => ['action' => 'submit', 'assessment_id' => $assessmentId, 'reference' => $refA,
            'token' => $tokenA, 'receipt' => $upload($receiptA), 'csrf' => $GLOBALS['csrfBySession'][$sessionB]]],
    ]);
    $ids = [];
    foreach ($simultaneous as [$status, $body]) {
        gcash54_check($status === 200 && ($body['ok'] ?? false), 'simultaneous submission accepted');
        $paymentId = (int)($body['payment_id'] ?? 0);
        $ids[] = $paymentId;
        if ($paymentId > 0) $createdPaymentIds[] = $paymentId;
    }
    gcash54_check(count(array_unique($ids)) === 1 && $ids[0] > 0, 'simultaneous submissions return one payment');
    $paymentId = $ids[0];
    $row = query("SELECT * FROM payments WHERE payment_id=?", [$paymentId])->fetch();
    gcash54_check($row && $row['status'] === 'pending' && $row['provider'] === 'gcash'
        && $row['provider_transaction_id'] === $refA && $row['receipt_reference'] === $refA,
        'payment stored as pending GCash with the reference');
    gcash54_check($row && $row['verified_at'] === null && $row['paid_at'] === null, 'payment is not marked paid');
    gcash54_check($row && (string)$row['amount'] === (string)$payable, 'exact payable amount stored');
    gcash54_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND provider='gcash'", [$assessmentId])->fetchColumn() === 1, 'only one pending payment exists');

    $relative = (string)($row['receipt_path'] ?? '');
    $stored = $uploadDir . '/' . $relative;
    gcash54_check($relative !== '' && is_file($stored), 'receipt stored in the private upload directory');
    gcash54_check(!str_starts_with(str_replace('\\', '/', (string)realpath($stored)), rtrim(str_replace('\\', '/', (string)realpath($root)), '/') . '/'), 'stored receipt is outside the web root');
    gcash54_check(hash_file('sha256', $stored) === $row['receipt_sha256'], 'stored receipt hash matches the ledger');
    $createdPaths[] = $relative;

    [$status, $body] = gcash54_post($endpoint, $submitFields, $sessionA);
    gcash54_check($status === 200 && (int)($body['payment_id'] ?? 0) === $paymentId && ($body['already_submitted'] ?? false) === true,
        'repeated click returns the same submission');
    gcash54_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND provider='gcash'", [$assessmentId])->fetchColumn() === 1, 'repeated click stored no duplicate');
    gcash54_check(gcash54_receipt_files($uploadDir) === $filesBefore + 1, 'repeated click stored no extra receipt file');

    [$status, $html] = gcash54_get($base . '/student/student_payment.php', $sessionA);
    gcash54_check($status === 200 && str_contains($html, 'status_pending_verification'), 'refreshed page shows PENDING status');
    gcash54_check(str_contains($html, 'View Payment') && str_contains($html, 'gcash_payment_status.php?payment_id=' . $paymentId), 'refreshed page shows View Payment');
    gcash54_check(!str_contains($html, 'data-gcash-assessment-id="' . $assessmentId . '"'), 'Pay Now is replaced for the pending assessment');
    gcash54_check(str_contains($html, '27,216.00'), 'outstanding balance is unchanged while pending');

    [$status, $html] = gcash54_get($base . '/student/gcash_payment_status.php?payment_id=' . $paymentId, $sessionA);
    gcash54_check($status === 200 && str_contains($html, 'Pending Verification') && str_contains($html, $refA), 'student can view their submitted payment details');

    [$status, $bytes, $contentType] = gcash54_get($base . '/student/gcash_receipt_view.php?payment_id=' . $paymentId, $sessionA);
    gcash54_check($status === 200 && str_contains((string)$contentType, 'image/png') && $bytes === file_get_contents($receiptA), 'student can view their own stored receipt');
    [$status] = gcash54_get($base . '/student/gcash_receipt_view.php?payment_id=' . $paymentId, $sessionC);
    gcash54_check($status === 404, 'another student cannot view the receipt');

    [$status, $body] = gcash54_post($endpoint, ['action' => 'validate', 'assessment_id' => $assessmentId,
        'reference' => $refB, 'receipt' => $upload($receiptB)], $sessionA);
    gcash54_check($status === 200 && !empty($body['token']), 'second receipt validated for pending check');
    [$status, $body] = gcash54_post($endpoint, ['action' => 'submit', 'assessment_id' => $assessmentId,
        'reference' => $refB, 'token' => $body['token'], 'receipt' => $upload($receiptB)], $sessionA);
    gcash54_check($status === 409 && ($body['status'] ?? '') === 'payment_pending', 'a second pending payment is rejected');
    gcash54_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=?", [$assessmentId])->fetchColumn() === 1, 'pending guard stored no duplicate');
    gcash54_check(gcash54_receipt_files($uploadDir) === $filesBefore + 1, 'pending guard stored no extra receipt file');

    gcash54_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL", [$assessmentId])->fetchColumn() === 0,
        'submission did not create a verified payment');
    gcash54_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='gcash_payment_submitted' AND entity_id=?", [$paymentId])->fetchColumn() >= 1,
        'submission audit entry recorded');
} finally {
    if ($studentId > 0) {
        try { query('DELETE FROM auth_rate_limits WHERE bucket_key=?', [hash_hmac('sha256', 'gcash-receipt-ocr:' . $studentId, app_key())]); } catch (Throwable) {}
    }
    if (is_resource($server)) {
        proc_terminate($server);
        if ($serverPid > 0 && function_exists('posix_kill')) {
            @posix_kill(-$serverPid, 15);
        }
        usleep(200000);
        proc_close($server);
    }
    foreach (array_unique($createdPaymentIds) as $id) {
        $receiptPath = query('SELECT receipt_path FROM payments WHERE payment_id=?', [$id])->fetchColumn();
        if (is_string($receiptPath) && $receiptPath !== '') $createdPaths[] = $receiptPath;
        query("DELETE FROM audit_logs WHERE action='gcash_payment_submitted' AND entity_id=?", [$id]);
        query('DELETE FROM payments WHERE payment_id=?', [$id]);
    }
    if ($demoPaymentId) query('DELETE FROM payments WHERE payment_id=?', [$demoPaymentId]);
    foreach (array_unique($createdPaths) as $relative) {
        $path = $uploadDir . '/' . $relative;
        if (is_file($path)) @unlink($path);
        $dir = dirname($path);
        if (is_dir($dir) && count(glob($dir . '/*') ?: []) === 0) @rmdir($dir);
    }
    $rootReceipts = $uploadDir . '/gcash-receipts';
    if (is_dir($rootReceipts) && count(glob($rootReceipts . '/*') ?: []) === 0) @rmdir($rootReceipts);
    if ($insertedSettings) query('DELETE FROM gcash_payment_settings WHERE id=1');
    if ($paymentsAutoIncrement !== null) {
        try { $pdo->exec('ALTER TABLE payments AUTO_INCREMENT=' . max(1, $paymentsAutoIncrement)); } catch (Throwable) {}
    }
    if (getenv('P54_KEEP') === '1') {
        echo 'TEST TEMP: ' . $tempDir . PHP_EOL;
    } else {
        foreach (glob($sessionDir . '/*') ?: [] as $file) if (is_file($file)) @unlink($file);
        if (is_dir($sessionDir)) @rmdir($sessionDir);
        foreach (glob($tempDir . '/*') ?: [] as $file) if (is_file($file)) @unlink($file);
    @rmdir($tempDir);
    }
    try { gcash54_mysql('DROP TRIGGER IF EXISTS ' . $failureTrigger); } catch (Throwable) {}
}
