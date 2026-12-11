<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';
set_exception_handler(static function (Throwable $error): never {
    $message = $error instanceof RuntimeException && str_starts_with($error->getMessage(), 'FAIL: ')
        ? $error->getMessage() : get_class($error);
    fwrite(STDERR, 'GCash settings role test aborted: ' . $message . PHP_EOL);
    exit(1);
});
function gsr_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}
function gsr_session(string $dir, string $id, int $userId, int $version, string $csrf): void {
    $data = 'user_id|i:' . $userId . ';auth_version|i:' . $version . ';last_seen|i:' . time() . ';csrf|s:64:"' . $csrf . '";';
    if (file_put_contents($dir . '/sess_' . $id, $data) === false) throw new RuntimeException('Could not create test session.');
}
function gsr_request(string $url, string $session, array $fields = [], bool $post = false): array {
    $curl = curl_init($url);
    $options = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADER => true, CURLOPT_COOKIE => 'EVSUPETITION=' . $session];
    if ($post) { $options[CURLOPT_POST] = true; $options[CURLOPT_POSTFIELDS] = $fields; }
    curl_setopt_array($curl, $options);
    $response = (string)curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $type = (string)curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    curl_close($curl);
    return [$status, substr($response, $headerSize), $type];
}

$pdo = db();
$roles = [];
foreach (['cashier', 'superadmin', 'student', 'accounting'] as $role) {
    $row = query('SELECT user_id,auth_version FROM users WHERE role=? AND is_active=1 ORDER BY user_id LIMIT 1', [$role])->fetch();
    if (!$row) throw new RuntimeException('Required active test role is unavailable: ' . $role);
    $roles[$role] = $row;
}
$studentAssessment = query("SELECT u.user_id,u.auth_version,a.assessment_id
    FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id
    JOIN petition_groups g ON g.group_id=p.group_id JOIN students s ON s.student_id=p.student_id
    JOIN users u ON u.user_id=s.user_id
    WHERE u.role='student' AND u.is_active=1 AND a.status='issued' AND g.status<>'cancelled'
      AND a.amount>COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.assessment_id=a.assessment_id
          AND pay.status='paid' AND pay.verified_at IS NOT NULL),0)
      AND NOT EXISTS(SELECT 1 FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status IN('pending','processing'))
    ORDER BY a.assessment_id LIMIT 1")->fetch();
if (!$studentAssessment) throw new RuntimeException('A synthetic student assessment for the read-only details check is unavailable.');
$roles['student'] = $studentAssessment;
if ((int)query("SELECT COUNT(*) FROM users WHERE role='cashier' AND is_active=1")->fetchColumn() !== 1) {
    throw new RuntimeException('Shared GCash settings permission is ambiguous with multiple active Cashiers.');
}
$original = query('SELECT account_number,qr_png,updated_by,updated_at FROM gcash_payment_settings WHERE id=1')->fetch() ?: null;
$paymentCountBefore = (int)query('SELECT COUNT(*) FROM payments')->fetchColumn();
$auditBefore = (int)query('SELECT COALESCE(MAX(audit_id),0) FROM audit_logs')->fetchColumn();
$temp = sys_get_temp_dir() . '/gcash-settings-role-' . bin2hex(random_bytes(6));
$sessions = $temp . '/sessions';
if (!mkdir($sessions, 0700, true)) throw new RuntimeException('Could not create test directory.');
$server = null; $serverPid = 0; $savedAuditIds = []; $pngPath = $temp . '/synthetic-qr.png';
$image = imagecreatetruecolor(240, 240); imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
$ink = imagecolorallocate($image, 128, 0, 32); imagerectangle($image, 20, 20, 220, 220, $ink); imagestring($image, 5, 70, 112, 'DEMO QR', $ink); imagepng($image, $pngPath); imagedestroy($image);
$ids = []; $csrf = [];
foreach ($roles as $role => $user) { $ids[$role] = 'gsr' . bin2hex(random_bytes(8)); $csrf[$role] = bin2hex(random_bytes(32)); }
try {
    gcash_store_settings('09123456789', (string)file_get_contents($pngPath), (int)$roles['cashier']['user_id']);
    $savedAuditIds[] = (int)query('SELECT MAX(audit_id) FROM audit_logs')->fetchColumn();
    gsr_check(gcash_payment_settings()['account_number'] === '09123456789', 'Cashier saves synthetic settings in the existing table');
    gsr_check(!gcash_settings_cashier_authorized((int)$roles['superadmin']['user_id'])
        && !gcash_settings_cashier_authorized((int)$roles['student']['user_id'])
        && !gcash_settings_cashier_authorized((int)$roles['accounting']['user_id']), 'only the sole active Cashier is authorized');

    foreach ($roles as $role => $user) gsr_session($sessions, $ids[$role], (int)$user['user_id'], (int)$user['auth_version'], $csrf[$role]);
    $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$probe) throw new RuntimeException('Could not reserve a local test port.');
    $address = stream_socket_get_name($probe, false); fclose($probe);
    $port = (int)substr((string)$address, strrpos((string)$address, ':') + 1);
    $env = getenv(); $env['APP_URL'] = 'http://127.0.0.1:' . $port; $env['SESSION_SECURE'] = '0';
    $server = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $sessions, '-S', '127.0.0.1:' . $port, 'tools/dev_router.php'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $temp . '/server.log', 'w'], 2 => ['file', $temp . '/server.log', 'w']], $pipes, dirname(__DIR__), $env);
    if (!is_resource($server)) throw new RuntimeException('Could not start the local test server.');
    $serverPid = (int)(proc_get_status($server)['pid'] ?? 0); $ready = false;
    for ($i=0; $i<100; $i++) { $socket=@fsockopen('127.0.0.1',$port,$connectError,$connectMessage,.1); if($socket){fclose($socket);$ready=true;break;} usleep(50000); }
    if (!$ready) throw new RuntimeException('Local test server did not start.');
    $base = 'http://127.0.0.1:' . $port;

    [$status,$html] = gsr_request($base . '/cashier/gcash_settings.php', $ids['cashier']);
    gsr_check($status===200 && str_contains($html,'GCash Settings') && str_contains($html,'09123456789')
        && str_contains($html,'Currently saved QR image') && str_contains($html,'cashier_ui.css?v=')
        && str_contains($html,'href="/cashier/gcash_settings.php"'), 'Cashier settings page renders saved details, nav item, and versioned CSS');
    [$status,$bytes,$type] = gsr_request($base . '/student/gcash_qr.php?download=1', $ids['cashier']);
    $expected = (string)query('SELECT qr_png FROM gcash_payment_settings WHERE id=1')->fetchColumn();
    gsr_check($status===200 && str_starts_with((string)$type,'image/png') && $bytes===$expected, 'Cashier can view the configured QR through the shared read endpoint');
    [$status,$bytes,$type] = gsr_request($base . '/student/gcash_qr.php?download=1', $ids['student']);
    gsr_check($status===200 && str_starts_with((string)$type,'image/png') && $bytes===$expected, 'student QR view and download remain available');
    [$status,$details] = gsr_request($base . '/student/gcash_payment_details.php?assessment_id='.(int)$studentAssessment['assessment_id'], $ids['student']);
    $details = json_decode($details,true);
    gsr_check($status===200 && is_array($details) && ($details['gcash_available']??false)
        && ($details['gcash_account_number']??'')==='09123456789'
        && ($details['qr_url']??'')==='/student/gcash_qr.php', 'student details return the Cashier-configured number and QR URL');

    foreach (['superadmin','student','accounting'] as $role) {
        [$status] = gsr_request($base . '/cashier/save_gcash_settings.php', $ids[$role], ['csrf'=>$csrf[$role]], true);
        gsr_check($status===403, ucfirst($role) . ' direct settings POST is rejected');
    }
    [$status] = gsr_request($base . '/superadmin/save_gcash_settings.php', $ids['superadmin'], ['csrf'=>$csrf['superadmin']], true);
    gsr_check($status===404, 'legacy Super Admin settings endpoint is disabled');
    [$status,$html] = gsr_request($base . '/superadmin/settings.php', $ids['superadmin']);
    gsr_check($status===200 && str_contains($html,'Student Registration Settings') && !str_contains($html,'GCash Payment Settings'), 'Super Admin retains registration settings without GCash controls');

    [$status] = gsr_request($base . '/cashier/save_gcash_settings.php', $ids['cashier'], [
        'csrf'=>$csrf['cashier'], 'gcash_account_number'=>'09999999999',
        'gcash_qr'=>new CURLFile($pngPath,'image/png','synthetic-qr.png')], true);
    gsr_check($status===303, 'authorized Cashier direct upload succeeds');
    $saved = gcash_payment_settings();
    $savedBytes = (string)query('SELECT qr_png FROM gcash_payment_settings WHERE id=1')->fetchColumn();
    $savedAuditIds[] = (int)query('SELECT MAX(audit_id) FROM audit_logs')->fetchColumn();
    gsr_check(($saved['account_number']??'')==='09999999999' && str_starts_with($savedBytes,"\x89PNG"), 'Cashier update persists number and normalized QR');
} finally {
    if (is_resource($server)) { proc_terminate($server); if($serverPid>0&&function_exists('posix_kill'))@posix_kill(-$serverPid,15); proc_close($server); }
    try {
        $pdo->beginTransaction();
        foreach (array_unique($savedAuditIds) as $auditId) query('DELETE FROM audit_logs WHERE audit_id=? AND action=?', [$auditId,'gcash_payment_settings.updated']);
        if ($original) {
            $stmt=$pdo->prepare('UPDATE gcash_payment_settings SET account_number=?,qr_png=?,updated_by=?,updated_at=? WHERE id=1');
            $stmt->bindValue(1,$original['account_number']); $stmt->bindValue(2,$original['qr_png'],PDO::PARAM_LOB);
            $stmt->bindValue(3,$original['updated_by'],PDO::PARAM_INT); $stmt->bindValue(4,$original['updated_at']); $stmt->execute();
        } else query('DELETE FROM gcash_payment_settings WHERE id=1');
        $pdo->commit();
    } catch (Throwable $error) { if($pdo->inTransaction())$pdo->rollBack(); throw $error; }
    foreach (glob($sessions . '/*') ?: [] as $file) if(is_file($file)) @unlink($file);
    if(is_dir($sessions))@rmdir($sessions);
    foreach (glob($temp . '/*') ?: [] as $file) if(is_file($file))@unlink($file);
    if(is_dir($temp))@rmdir($temp);
}
$restored = query('SELECT account_number,qr_png,updated_by,updated_at FROM gcash_payment_settings WHERE id=1')->fetch() ?: null;
$settingsRestored = $original === null ? $restored === null : ($restored !== null
    && $restored['account_number'] === $original['account_number']
    && (int)$restored['updated_by'] === (int)$original['updated_by']
    && $restored['updated_at'] === $original['updated_at']
    && hash('sha256',(string)$restored['qr_png']) === hash('sha256',(string)$original['qr_png']));
gsr_check($settingsRestored, 'original saved settings are restored after synthetic testing');
gsr_check((int)query('SELECT COUNT(*) FROM payments')->fetchColumn() === $paymentCountBefore, 'payment record count is unchanged by settings tests');
