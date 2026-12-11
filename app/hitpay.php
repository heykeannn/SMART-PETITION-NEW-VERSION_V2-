<?php
declare(strict_types=1);
require_once __DIR__ . '/group_accounting.php';

function hitpay_config(): array {
    $mode = strtolower(env('HITPAY_MODE', 'sandbox'));
    $enabled = env('HITPAY_ENABLED', 'false') === 'true' || env('HITPAY_ENABLED', '0') === '1';
    $liveEnabled = env('HITPAY_LIVE_PAYMENTS_ENABLED', 'false') === 'true' || env('HITPAY_LIVE_PAYMENTS_ENABLED', '0') === '1';
    return [
        'enabled' => $enabled && $mode === 'sandbox' && !$liveEnabled,
        'configured' => $enabled && $mode === 'sandbox' && !$liveEnabled
            && env('HITPAY_API_KEY') !== '' && env('HITPAY_WEBHOOK_SALT') !== '',
        'mode' => $mode,
        'api_key' => env('HITPAY_API_KEY'),
        'webhook_salt' => env('HITPAY_WEBHOOK_SALT'),
        'currency' => strtoupper(env('HITPAY_CURRENCY', 'PHP')),
        'api_base' => $mode === 'sandbox' ? 'https://api.sandbox.hit-pay.com' : '',
        'methods' => array_values(array_filter(array_map('trim', explode(',', env('HITPAY_SANDBOX_METHODS', 'card'))))),
    ];
}

function hitpay_available(): bool {
    $config = hitpay_config();
    return $config['enabled'] && $config['configured'] && $config['currency'] === 'PHP'
        && extension_loaded('curl') && $config['methods'] === ['card']
        && hitpay_schema_ready()
        && filter_var(env('HITPAY_REDIRECT_URL'), FILTER_VALIDATE_URL)
        && filter_var(env('HITPAY_WEBHOOK_URL'), FILTER_VALIDATE_URL)
        && parse_url(env('HITPAY_WEBHOOK_URL'), PHP_URL_SCHEME) === 'https';
}

function hitpay_schema_ready(): bool {
    static $ready;
    if ($ready !== null) return $ready;
    try {
        $ready=(int)query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('hitpay_payment_attempts','hitpay_payment_audit_events')")->fetchColumn()===2;
    } catch (Throwable) { $ready=false; }
    return $ready;
}

function hitpay_checkout_url_is_valid(string $url): bool {
    $parts = parse_url($url);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) return false;
    $allowed = ['securecheckout.sandbox.hit-pay.com'];
    return in_array(strtolower((string)($parts['host'] ?? '')), $allowed, true)
        && str_starts_with((string)($parts['path'] ?? ''), '/payment-request/');
}

function hitpay_encode_form_body(array $body): string {
    return http_build_query($body, '', '&', PHP_QUERY_RFC1738);
}

/** Server-to-server HitPay call. Test transports return [status, decoded JSON] without exposing credentials. */
function hitpay_api(string $method, string $path, ?array $body = null, ?callable $transport = null): array {
    $config = hitpay_config();
    if (!$config['configured'] || $config['mode'] !== 'sandbox' || $config['api_base'] === '') {
        throw new RuntimeException('HitPay sandbox configuration is unavailable.');
    }
    if (!preg_match('#^/v1/payment-requests(?:/[A-Za-z0-9-]+)?$#D', $path)) throw new InvalidArgumentException('Invalid HitPay API path.');
    $url = $config['api_base'] . $path;
    if ($transport !== null) return $transport($method, $url, $body, $config['api_key']);
    $curl = curl_init($url);
    $headers = ['X-BUSINESS-API-KEY: ' . $config['api_key'], 'Accept: application/json', 'X-Requested-With: XMLHttpRequest'];
    if ($body !== null) $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CUSTOMREQUEST=>$method,
        CURLOPT_HTTPHEADER=>$headers, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
    if ($body !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, hitpay_encode_form_body($body));
    $raw = curl_exec($curl); $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE); $error = curl_errno($curl);
    curl_close($curl);
    if ($raw === false || $error !== 0) throw new RuntimeException('HitPay request timed out or could not connect.');
    $decoded = json_decode((string)$raw, true);
    if (!is_array($decoded)) throw new RuntimeException('HitPay returned an invalid response.');
    return [$status, $decoded];
}

function hitpay_audit(?int $attemptId, string $type, string $result, ?string $raw = null): void {
    query('INSERT INTO hitpay_payment_audit_events (attempt_id,event_type,payload_sha256,result_code) VALUES (?,?,?,?)',
        [$attemptId, substr($type,0,60), $raw === null ? null : hash('sha256',$raw), substr($result,0,40)]);
}

function hitpay_attempt_for_student(int $studentId, int $assessmentId): ?array {
    if (!hitpay_schema_ready()) return null;
    return query('SELECT * FROM hitpay_payment_attempts WHERE student_id=? AND assessment_id=? ORDER BY attempt_id DESC LIMIT 1',
        [$studentId,$assessmentId])->fetch() ?: null;
}

function hitpay_start_checkout(int $studentId, int $assessmentId): array {
    if (!hitpay_available()) throw new DomainException('Online payment is unavailable. Sandbox credentials and valid PHP currency configuration are required.');
    $config = hitpay_config(); $pdo = db();
    $pdo->beginTransaction();
    try {
        $row = query("SELECT a.assessment_id,a.petition_id,a.revision_no,a.amount,a.currency,a.status,p.student_id,p.group_id,p.reference_no,
                g.status AS group_status,s.first_name,s.last_name,u.email,
                (SELECT COALESCE(SUM(pay.amount),0) FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status='paid' AND pay.verified_at IS NOT NULL) AS paid_amount
            FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id
            JOIN petition_groups g ON g.group_id=p.group_id JOIN students s ON s.student_id=p.student_id JOIN users u ON u.user_id=s.user_id
            WHERE a.assessment_id=? FOR UPDATE", [$assessmentId])->fetch();
        if (!$row || (int)$row['student_id'] !== $studentId) throw new DomainException('Assessment not found.');
        if ($row['status'] !== 'issued' || $row['group_status'] === 'cancelled') throw new DomainException('This assessment is not payable.');
        if (strtoupper((string)$row['currency']) !== 'PHP' || $config['currency'] !== 'PHP') throw new DomainException('HitPay currency does not match this PHP assessment. No currency conversion is allowed.');
        $outstanding = money_cents((string)$row['amount']) - money_cents((string)$row['paid_amount']);
        if ($outstanding <= 0) throw new DomainException('This assessment has no outstanding balance.');
        if (query("SELECT 1 FROM hitpay_payment_attempts WHERE student_id=? AND assessment_id=? AND assessment_revision=? AND environment='sandbox' AND status='paid' LIMIT 1",
            [$studentId,$assessmentId,$row['revision_no']])->fetchColumn()) throw new DomainException('A sandbox test payment was already verified for this assessment. It is not credited to official records.');
        $existing = query("SELECT * FROM hitpay_payment_attempts WHERE student_id=? AND assessment_id=? AND environment='sandbox'
            AND status IN ('pending','processing') ORDER BY attempt_id DESC LIMIT 1 FOR UPDATE", [$studentId,$assessmentId])->fetch();
        if ($existing) { $pdo->commit(); return $existing; }
        $reference = 'EVSUH-' . strtoupper(bin2hex(random_bytes(12)));
        query("INSERT INTO hitpay_payment_attempts (payment_reference,student_id,petition_id,group_id,assessment_id,assessment_revision,amount,currency,environment,status)
            VALUES (?,?,?,?,?,?,?,'PHP','sandbox','pending')", [$reference,$studentId,$row['petition_id'],$row['group_id'],$assessmentId,$row['revision_no'],cents_decimal($outstanding)]);
        $attemptId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    try {
        $redirect = env('HITPAY_REDIRECT_URL');
        if (!filter_var($redirect, FILTER_VALIDATE_URL) || !in_array(parse_url($redirect,PHP_URL_SCHEME), ['https','http'], true)) throw new RuntimeException('Configure a valid HITPAY_REDIRECT_URL.');
        $payload = ['amount'=>number_format($outstanding/100,2,'.',''),'currency'=>'PHP','payment_methods'=>$config['methods'],
            'email'=>$row['email'],'name'=>trim($row['first_name'].' '.$row['last_name']),'purpose'=>'EVSU petition assessment '.$row['reference_no'],
            'reference_number'=>$reference,'redirect_url'=>$redirect,'allow_repeated_payments'=>'false','send_email'=>'false','send_sms'=>'false'];
        [$status,$response] = hitpay_api('POST','/v1/payment-requests',$payload);
        $checkout=(string)($response['url'] ?? ''); $requestId=(string)($response['id'] ?? '');
        if ($status < 200 || $status >= 300) {
            query("UPDATE hitpay_payment_attempts SET status='failed' WHERE attempt_id=? AND status='pending'",[$attemptId]);
            hitpay_audit($attemptId,'checkout_create','provider_rejected');
            throw new RuntimeException('HitPay could not create a valid hosted checkout.');
        }
        if ($requestId === '') {
            hitpay_audit($attemptId,'checkout_create','invalid_provider_response');
            throw new RuntimeException('HitPay returned an incomplete response.');
        }
        if (!hitpay_checkout_url_is_valid($checkout)) {
            query("UPDATE hitpay_payment_attempts SET provider_request_id=?,status='processing' WHERE attempt_id=? AND status='pending'",[$requestId,$attemptId]);
            hitpay_audit($attemptId,'checkout_create','invalid_checkout_url');
            throw new RuntimeException('HitPay returned an untrusted checkout URL.');
        }
        query("UPDATE hitpay_payment_attempts SET provider_request_id=?,checkout_url=?,status='processing' WHERE attempt_id=? AND status='pending'", [$requestId,$checkout,$attemptId]);
        hitpay_audit($attemptId,'checkout_create','created');
        return query('SELECT * FROM hitpay_payment_attempts WHERE attempt_id=?',[$attemptId])->fetch();
    } catch (Throwable $error) {
        // Keep unresolved requests locked as processing if the provider outcome is ambiguous.
        query("UPDATE hitpay_payment_attempts SET status='processing' WHERE attempt_id=? AND status='pending'",[$attemptId]);
        hitpay_audit($attemptId,'checkout_create','unavailable');
        throw new DomainException('The checkout could not be confirmed. Check status before trying again.');
    }
}

function hitpay_resolve_status(string $providerStatus): string {
    return match (strtolower($providerStatus)) {
        'completed' => 'paid', 'failed' => 'failed', 'expired' => 'expired', 'canceled','cancelled' => 'cancelled', default => 'processing'
    };
}

/** Re-read the request from HitPay; neither a redirect nor a webhook payload can itself credit an assessment. */
function hitpay_reconcile_request(string $requestId, string $event='status_check', ?string $raw=null): array {
    if (!preg_match('/^[A-Za-z0-9-]{8,100}$/D',$requestId)) throw new DomainException('Invalid payment request reference.');
    $attempt=query("SELECT * FROM hitpay_payment_attempts WHERE environment='sandbox' AND provider_request_id=?",[$requestId])->fetch();
    if (!$attempt) throw new DomainException('Payment request not found.');
    if ($attempt['status']==='paid') return $attempt;
    [$http,$provider]=hitpay_api('GET','/v1/payment-requests/'.rawurlencode($requestId));
    if ($http < 200 || $http >= 300 || (string)($provider['id']??'') !== $requestId) throw new RuntimeException('HitPay status is temporarily unavailable.');
    $status=hitpay_resolve_status((string)($provider['status']??''));
    $amount=money_cents((string)($provider['amount']??'0')); $currency=strtoupper((string)($provider['currency']??''));
    $payment=$provider['payments'][0]??[]; $transaction=(string)($payment['id']??$provider['payment_id']??'');
    if ($status==='paid' && ($amount!==money_cents((string)$attempt['amount']) || $currency!==$attempt['currency'] || $transaction==='')) {
        $status='reconciliation_required';
    }
    $pdo=db(); $pdo->beginTransaction();
    try {
        $locked=query('SELECT * FROM hitpay_payment_attempts WHERE attempt_id=? FOR UPDATE',[$attempt['attempt_id']])->fetch();
        if ($locked['status']!=='paid') {
            $assessment=query('SELECT amount,revision_no,status FROM fee_assessments WHERE assessment_id=? FOR UPDATE',[$attempt['assessment_id']])->fetch();
            $alreadyPaid=$assessment ? money_cents((string)query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL",[$attempt['assessment_id']])->fetchColumn()) : 0;
            $currentOutstanding=$assessment ? money_cents((string)$assessment['amount'])-$alreadyPaid : -1;
            if ($status==='paid' && (!$assessment || $assessment['status']!=='issued' || (int)$assessment['revision_no']!==(int)$attempt['assessment_revision'] || $currentOutstanding!==money_cents((string)$attempt['amount']))) $status='reconciliation_required';
            $receipt=$status==='paid' ? ('TEST-HITPAY-'.strtoupper(bin2hex(random_bytes(6)))) : null;
            query('UPDATE hitpay_payment_attempts SET status=?,provider_transaction_id=COALESCE(NULLIF(?,\'\'),provider_transaction_id),payment_method=?,receipt_control_number=COALESCE(receipt_control_number,?),verified_at=IF(? IN (\'paid\',\'reconciliation_required\'),UTC_TIMESTAMP(),verified_at),paid_at=IF(?=\'paid\',UTC_TIMESTAMP(),paid_at) WHERE attempt_id=?',
                [$status,$transaction,(string)($payment['payment_method']??''),$receipt,$status,$status,$attempt['attempt_id']]);
            hitpay_audit((int)$attempt['attempt_id'],$event,$status,$raw);
        }
        $pdo->commit();
    } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack(); throw $error; }
    return query('SELECT * FROM hitpay_payment_attempts WHERE attempt_id=?',[$attempt['attempt_id']])->fetch();
}

function hitpay_verify_webhook(string $raw,string $signature): bool {
    $salt=hitpay_config()['webhook_salt'];
    return $salt!=='' && preg_match('/^[a-f0-9]{64}$/iD',$signature)===1
        && hash_equals(hash_hmac('sha256',$raw,$salt),strtolower($signature));
}
