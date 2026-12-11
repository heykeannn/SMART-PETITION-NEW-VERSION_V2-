<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';

function gcash53_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}

function gcash53_receipt(string $path, string $reference): void {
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

function gcash53_pdf(string $path, string $reference): void {
    $ps = $path . '.ps';
    $content = "%!PS\n/Helvetica-Bold findfont 26 scalefont setfont\n72 720 moveto (GCash Payment Receipt) show\n"
        . "/Helvetica findfont 16 scalefont setfont\n72 670 moveto (Reference No.) show\n"
        . "/Helvetica-Bold findfont 26 scalefont setfont\n72 630 moveto ({$reference}) show\n"
        . "/Helvetica findfont 16 scalefont setfont\n72 580 moveto (PHP 27,216.00) show\n"
        . "72 550 moveto (Synthetic demo receipt - not a real transaction) show\nshowpage\n";
    file_put_contents($ps, $content);
    exec('/usr/bin/ps2pdf ' . escapeshellarg($ps) . ' ' . escapeshellarg($path), $output, $code);
    @unlink($ps);
    if ($code !== 0 || !is_file($path)) throw new RuntimeException('Could not create synthetic PDF receipt.');
}

function gcash53_request(string $url, array $fields, string $sessionId): array {
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_COOKIE => 'EVSUPETITION=' . $sessionId,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 60,
    ]);
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    return [$status, json_decode((string)$body, true), (string)$body];
}

$root = dirname(__DIR__);
$pdo = db();
$tempDir = sys_get_temp_dir() . '/gcash-phase53-' . bin2hex(random_bytes(6));
$sessionDir = $tempDir . '/sessions';
if (!mkdir($sessionDir, 0700, true)) throw new RuntimeException('Could not create test temp directory.');
$sessionId = 'phase53' . bin2hex(random_bytes(8));
$server = null;
$serverPipes = [];
$insertedSettings = false;
$duplicatePaymentId = null;
$paymentsAutoIncrement = null;
$studentId = 0;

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
        ORDER BY a.assessment_id LIMIT 1")->fetch();
    gcash53_check((bool)$student, 'demo student with an outstanding assessment is available');
    $studentId = (int)$student['student_id'];
    $userId = (int)$student['user_id'];
    $assessmentId = (int)$student['assessment_id'];
    $otherAssessment = query("SELECT a.assessment_id FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id
        WHERE p.student_id<>? AND a.status='issued' LIMIT 1", [$studentId])->fetchColumn();
    gcash53_check($otherAssessment !== false, 'another student assessment is available for access control test');

    $originalSettings = gcash_payment_settings();
    if (!$originalSettings) {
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

    $token = str_repeat('c', 64);
    $sessionData = 'user_id|i:' . $userId . ';auth_version|i:' . (int)$student['auth_version']
        . ';last_seen|i:' . time() . ';csrf|s:64:"' . $token . '";';
    if (file_put_contents($sessionDir . '/sess_' . $sessionId, $sessionData) === false) throw new RuntimeException('Could not create test session.');

    $probe = stream_socket_server('tcp://127.0.0.1:0', $probeError, $probeMessage);
    if (!$probe) throw new RuntimeException('Could not reserve a test port.');
    $port = (int)substr((string)stream_socket_get_name($probe, false), strrpos((string)stream_socket_get_name($probe, false), ':') + 1);
    fclose($probe);
    $log = $tempDir . '/server.log';
    $env = getenv();
    $env['APP_URL'] = 'http://127.0.0.1:' . $port;
    $env['SESSION_SECURE'] = '0';
    $server = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $sessionDir, '-S', '127.0.0.1:' . $port, 'tools/dev_router.php'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'w']], $serverPipes, $root, $env);
    if (!is_resource($server)) throw new RuntimeException('Could not start test server.');
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($socket) { fclose($socket); $ready = true; break; }
        usleep(50000);
    }
    gcash53_check($ready, 'local test HTTP server started');
    $endpoint = 'http://127.0.0.1:' . $port . '/student/gcash_validate_payment.php';
    $validReceipt = $tempDir . '/valid.png';
    $otherReceipt = $tempDir . '/other.png';
    $blankReceipt = $tempDir . '/blank.png';
    $pdfReceipt = $tempDir . '/valid.pdf';
    $invalidFile = $tempDir . '/invalid.png';
    gcash53_receipt($validReceipt, '0001234567890');
    gcash53_receipt($otherReceipt, '0001112223334');
    gcash53_receipt($blankReceipt, '');
    gcash53_pdf($pdfReceipt, '0009876543210');
    file_put_contents($invalidFile, 'this is not an image');

    $base = ['csrf' => $token, 'action' => 'validate', 'assessment_id' => $assessmentId];
    $upload = static fn(string $path, string $mime): CURLFile => new CURLFile($path, $mime, basename($path));

    [$s, $body] = gcash53_request($endpoint, $base + ['receipt' => $upload($validReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 422 && ($body['status'] ?? '') === 'reference_required', 'missing transaction reference rejected');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890'], $sessionId);
    gcash53_check($s === 422 && ($body['status'] ?? '') === 'receipt_required', 'missing receipt rejected');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890', 'receipt' => $upload($invalidFile, 'image/png')], $sessionId);
    gcash53_check($s === 422 && ($body['status'] ?? '') === 'invalid_receipt', 'invalid image upload rejected');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890', 'receipt' => $upload($otherReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 422 && ($body['status'] ?? '') === 'reference_mismatch'
        && ($body['ocr_reference'] ?? '') === '0001112223334', 'mismatched receipt reference rejected');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890', 'receipt' => $upload($blankReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 422 && in_array($body['status'] ?? '', ['ocr_unreadable', 'reference_not_found'], true), 'unreadable receipt rejected');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '12345', 'receipt' => $upload($validReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 422 && ($body['status'] ?? '') === 'invalid_reference', 'invalid reference format rejected');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890', 'receipt' => $upload($validReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 200 && ($body['ok'] ?? false) && ($body['reference'] ?? '') === '0001234567890'
        && ($body['ocr_reference'] ?? '') === '0001234567890', 'matching leading-zero reference validated');
    gcash53_check(isset($body['token']) && ($body['persisted'] ?? true) === false, 'validation returns a non-persisted server token');
    $validationToken = (string)($body['token'] ?? '');

    [$s, $body] = gcash53_request($endpoint, ['csrf' => $token, 'action' => 'revalidate',
        'assessment_id' => $assessmentId, 'reference' => '0001234567890', 'token' => $validationToken], $sessionId);
    gcash53_check($s === 200 && ($body['ok'] ?? false) && ($body['persisted'] ?? true) === false, 'server-side revalidation succeeds');

    [$s, $body] = gcash53_request($endpoint, ['csrf' => $token, 'action' => 'revalidate',
        'assessment_id' => $assessmentId, 'reference' => '0001234567890', 'token' => 'forged.token'], $sessionId);
    gcash53_check($s === 422 && ($body['status'] ?? '') === 'invalid_validation', 'forged validation token rejected');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0009876543210', 'receipt' => $upload($pdfReceipt, 'application/pdf')], $sessionId);
    gcash53_check($s === 200 && ($body['ocr_reference'] ?? '') === '0009876543210', 'one-page PDF receipt is processed locally');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890', 'receipt' => $upload($pdfReceipt, 'application/pdf')], $sessionId);
    gcash53_check($s === 422 && ($body['status'] ?? '') === 'reference_mismatch', 'changed receipt file invalidates the reference match');

    $paymentsAutoIncrement = (int)query("SELECT AUTO_INCREMENT FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name='payments'")->fetchColumn();
    query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,receipt_reference,idempotency_key,status)
        VALUES (?,1.00,'PHP','demo_gcash_validation',?,?,?,'pending')",
        [$assessmentId, '0001234567890', '0001234567890', 'phase53-demo-' . bin2hex(random_bytes(6))]);
    $duplicatePaymentId = (int)$pdo->lastInsertId();
    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890', 'receipt' => $upload($validReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 409 && ($body['status'] ?? '') === 'reference_used', 'already-used reference rejected');

    [$s, $body] = gcash53_request($endpoint, ['csrf' => $token, 'action' => 'validate', 'assessment_id' => (int)$otherAssessment,
        'reference' => '0001234567890', 'receipt' => $upload($validReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 404, 'another student assessment denied');

    [$s, $body] = gcash53_request($endpoint, ['action' => 'validate', 'assessment_id' => $assessmentId,
        'reference' => '0001234567890', 'receipt' => $upload($validReceipt, 'image/png')], $sessionId);
    gcash53_check($s === 419, 'missing CSRF token cannot bypass server validation');

    [$s, $body] = gcash53_request($endpoint, $base + ['reference' => '0001234567890', 'receipt' => $upload($validReceipt, 'image/png')], 'not-a-session');
    gcash53_check($s === 419, 'unauthenticated POST without CSRF is rejected');

    $curl = curl_init($endpoint);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30]);
    curl_exec($curl);
    $anonymousStatus = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    gcash53_check($anonymousStatus === 303, 'unauthenticated validation request redirects to student login');
} finally {
    if ($studentId > 0) {
        try {
            query('DELETE FROM auth_rate_limits WHERE bucket_key=?', [hash_hmac('sha256', 'gcash-receipt-ocr:' . $studentId, app_key())]);
        } catch (Throwable) {
        }
    }
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($duplicatePaymentId) {
        query('DELETE FROM payments WHERE payment_id=?', [$duplicatePaymentId]);
        if ($paymentsAutoIncrement !== null) {
            try { $pdo->exec('ALTER TABLE payments AUTO_INCREMENT=' . max(1, $paymentsAutoIncrement)); } catch (Throwable) {}
        }
    }
    if ($insertedSettings) query('DELETE FROM gcash_payment_settings WHERE id=1');
    @unlink($sessionDir . '/sess_' . $sessionId);
    foreach (glob($tempDir . '/*') ?: [] as $file) if (is_file($file)) @unlink($file);
    foreach (glob($sessionDir . '/*') ?: [] as $file) if (is_file($file)) @unlink($file);
    @rmdir($sessionDir);
    @rmdir($tempDir);
}
