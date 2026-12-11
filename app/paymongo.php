<?php

declare(strict_types=1);
require_once __DIR__.'/config.php';

/** Server-side, test-mode-only PayMongo Hosted Checkout primitives. No database access. */
final class PayMongoApiException extends RuntimeException
{
    public function __construct(public readonly int $httpStatus, string $message)
    {
        parent::__construct($message);
    }
}

function paymongo_config(): array
{
    $mode = strtolower(env('PAYMONGO_MODE', 'test'));
    // Phase 5.1 retires provider checkout, including existing direct URLs and webhook delivery.
    $enabled = false;
    $liveEnabled = in_array(strtolower(env('PAYMONGO_LIVE_PAYMENTS_ENABLED', 'false')), ['1', 'true'], true);
    $secret = env('PAYMONGO_SECRET_KEY');
    $webhookSecret = env('PAYMONGO_WEBHOOK_SECRET');
    $currency = strtoupper(env('PAYMONGO_CURRENCY', 'PHP'));
    $targetDatabase = env('PAYMONGO_TEST_DATABASE');
    $dbName = env('DB_DATABASE');
    $databaseAllowed = paymongo_database_name_is_allowed($dbName, $targetDatabase);
    $configured = $enabled && ! $liveEnabled && env('APP_ENV') === 'test' && $mode === 'test' && $currency === 'PHP' && $databaseAllowed
        && preg_match('/^sk_test_[A-Za-z0-9_-]+$/D', $secret) === 1
        && $webhookSecret !== '' && trim($webhookSecret) === $webhookSecret;

    return [
        'enabled' => $configured,
        'configured' => $configured,
        'mode' => $mode,
        'secret_key' => $secret,
        'webhook_secret' => $webhookSecret,
        'currency' => $currency,
        'api_base' => $mode === 'test' ? 'https://api.paymongo.com' : '',
        'database' => $databaseAllowed ? $targetDatabase : '',
    ];
}

function paymongo_database_name_is_allowed(string $configuredDatabase, string $allowlistedDatabase): bool
{
    return preg_match('/^evsu_paymongo_test_[a-f0-9]{10}$/D', $allowlistedDatabase) === 1
        && hash_equals($allowlistedDatabase, $configuredDatabase)
        && ! hash_equals('evsu_petition_system', $configuredDatabase)
        && ! hash_equals('evsu_phase9_3_demo_a73a36f127', $configuredDatabase);
}

function paymongo_runtime_grant_is_dml_only(string $grant): bool
{
    if (preg_match('/\bon\s+`?\*`?\.\*/i', $grant)) {
        return false;
    }
    if (! preg_match('/^grant\s+(.+?)\s+on\s+/i', trim($grant), $match)) {
        return false;
    }
    if (preg_match('/\bwith\s+grant\s+option\b/i', $grant)) {
        return false;
    }
    $allowed = ['select', 'insert', 'update', 'delete', 'execute'];
    $privileges = array_map(static fn (string $item): string => trim(strtolower($item)), explode(',', $match[1]));

    return $privileges !== [] && count(array_diff($privileges, $allowed)) === 0;
}

/** This check runs only after the configured DB name passes the exact disposable-name allowlist. */
function paymongo_database_ready(): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $config = paymongo_config();
    if (! $config['configured']) {
        return $ready = false;
    }
    try {
        $pdo = db();
        $actual = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (! hash_equals($config['database'], $actual)) {
            return $ready = false;
        }
        $grantRows = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $scopedGrant = false;
        foreach ($grantRows as $grant) {
            $grant = strtolower((string) $grant);
            if (str_contains($grant, 'evsu_petition_system') || str_contains($grant, 'evsu_phase9_3_demo_a73a36f127')) {
                return $ready = false;
            }
            if (preg_match('/\\bon\\s+`?\\*`?\\.\\*/', $grant) && ! str_contains($grant, 'usage')) {
                return $ready = false;
            }
            if (str_contains($grant, strtolower($config['database']))) {
                if (! paymongo_runtime_grant_is_dml_only($grant)) {
                    return $ready = false;
                }
                $scopedGrant = true;
            } elseif (! str_contains($grant, 'usage')) {
                return $ready = false;
            }
        }
        if (! $scopedGrant) {
            return $ready = false;
        }
        $required = ['paymongo_checkout_sessions', 'paymongo_webhook_events', 'payment_confirmations'];
        $stmt = $pdo->prepare('SELECT table_name FROM information_schema.tables WHERE table_schema=? AND table_name IN (?,?,?)');
        $stmt->execute([$actual, ...$required]);
        if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== count($required)) {
            return $ready = false;
        }
        $marker = $pdo->prepare('SELECT 1 FROM schema_versions WHERE version=46');
        $marker->execute();

        return $ready = (bool) $marker->fetchColumn();
    } catch (Throwable) {
        return $ready = false;
    }
}

function paymongo_test_enabled(): bool
{
    return paymongo_config()['configured'] && paymongo_database_ready();
}

function paymongo_require_test_enabled(): void
{
    if (! paymongo_test_enabled()) {
        throw new DomainException('PayMongo test checkout is unavailable in this isolated environment.');
    }
}

function paymongo_amount_cents(string $amount): int
{
    if (! preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $amount, $m)) {
        throw new DomainException('Payment amount must have at most two decimal places.');
    }

    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}

function paymongo_checkout_request_payload(int $amountCents, string $reference, string $description, string $successUrl, string $cancelUrl): array
{
    if ($amountCents < 1 || ! preg_match('/^EVSU-PM-[A-Z0-9-]{10,48}$/D', $reference)) {
        throw new InvalidArgumentException('Invalid PayMongo checkout amount or reference.');
    }
    foreach ([$successUrl, $cancelUrl] as $url) {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('PayMongo return URLs must be absolute HTTPS URLs.');
        }
    }
    $description = trim($description);
    if ($description === '' || strlen($description) > 120 || preg_match('/[\r\n]/', $description)) {
        throw new InvalidArgumentException('Invalid checkout description.');
    }

    return ['data' => ['attributes' => [
        'line_items' => [[
            'name' => 'EVSU Petition Assessment',
            'description' => $description,
            'amount' => $amountCents,
            'currency' => 'PHP',
            'quantity' => 1,
        ]],
        'payment_method_types' => ['gcash'],
        'success_url' => $successUrl,
        'cancel_url' => $cancelUrl,
        'reference_number' => $reference,
        'send_email_receipt' => false,
        'pass_on_fees' => false,
        'metadata' => ['source' => 'evsu_petition_portal', 'purpose' => 'student_assessment_payment'],
    ]]];
}

/** Trusted database-loaded assessment context must be supplied by a later isolated repository. */
function paymongo_validate_assessment_context(array $assessment, int $signedInStudentId, string $requestedCurrency = 'PHP'): int
{
    if ($signedInStudentId < 1 || (int) ($assessment['student_id'] ?? 0) !== $signedInStudentId) {
        throw new DomainException('Assessment not found.');
    }
    if (($assessment['status'] ?? '') !== 'issued' || strtoupper((string) ($assessment['currency'] ?? '')) !== 'PHP'
        || strtoupper($requestedCurrency) !== 'PHP') {
        throw new DomainException('Only issued PHP assessments are payable through PayMongo.');
    }
    $total = paymongo_amount_cents((string) ($assessment['amount'] ?? ''));
    $paid = paymongo_amount_cents((string) ($assessment['verified_paid_amount'] ?? '0'));
    $outstanding = $total - $paid;
    if ($outstanding < 1) {
        throw new DomainException('This assessment has no outstanding balance.');
    }

    return $outstanding;
}

/** API transport is injectable; tests use only the injected branch. */
function paymongo_api_request(string $method, string $path, ?array $payload = null, ?callable $transport = null, string $idempotencyKey = ''): array
{
    $config = paymongo_config();
    if ($transport === null) {
        if (! in_array(strtolower(env('PAYMONGO_TEST_API_REQUESTS_ENABLED', 'false')), ['1', 'true'], true)) {
            throw new RuntimeException('PayMongo network requests are disabled in this phase.');
        }
        paymongo_require_test_enabled();
    } elseif (PHP_SAPI !== 'cli' || env('APP_ENV') !== 'test') {
        throw new RuntimeException('Injected PayMongo transports are limited to isolated CLI tests.');
    }
    $method = strtoupper($method);
    $validCreatePath = $method === 'POST' && $path === '/v2/checkout_sessions';
    $validRetrievePath = $method === 'GET' && preg_match('#^/v1/checkout_sessions/[A-Za-z0-9_-]+$#D', $path) === 1;
    if (! $validCreatePath && ! $validRetrievePath) {
        throw new InvalidArgumentException('Unsupported PayMongo API request.');
    }
    if ($idempotencyKey !== '' && ! preg_match('/^[A-Za-z0-9_-]{16,255}$/D', $idempotencyKey)) {
        throw new InvalidArgumentException('Invalid PayMongo idempotency key.');
    }
    $body = $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($idempotencyKey !== '') {
        $headers[] = 'Idempotency-Key: '.$idempotencyKey;
    }
    if ($transport !== null) {
        $response = $transport(strtoupper($method), $path, $body, $headers, $config['secret_key']);
        if (! is_array($response) || ! isset($response['status'], $response['body'])) {
            throw new RuntimeException('Invalid injected PayMongo transport result.');
        }
        $status = (int) $response['status'];
        $raw = (string) $response['body'];
    } else {
        if (! $config['enabled'] || ! function_exists('curl_init')) {
            throw new RuntimeException('PayMongo test transport is unavailable.');
        }
        $handle = curl_init($config['api_base'].$path);
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => array_merge($headers, ['Authorization: Basic '.base64_encode($config['secret_key'].':')]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_errno($handle);
        curl_close($handle);
        if ($error !== 0 || ! is_string($raw)) {
            throw new RuntimeException('PayMongo request failed; reconcile this attempt before retrying.');
        }
    }
    $decoded = json_decode($raw, true);
    if (! is_array($decoded)) {
        throw new PayMongoApiException($status, 'PayMongo returned an unreadable response.');
    }
    if ($status < 200 || $status >= 300) {
        throw new PayMongoApiException($status, 'PayMongo rejected the test checkout request (HTTP '.$status.').');
    }

    return $decoded;
}

function paymongo_checkout_url_is_valid(string $url): bool
{
    $parts = parse_url($url);

    return is_array($parts) && ($parts['scheme'] ?? '') === 'https'
        && strtolower((string) ($parts['host'] ?? '')) === 'checkout.paymongo.com'
        && ! isset($parts['user']) && ! isset($parts['pass']);
}

function paymongo_validate_checkout_response(array $response, ?string $expectedReference = null): array
{
    $data = $response['data'] ?? [];
    $attributes = $data['attributes'] ?? [];
    $id = (string) ($data['id'] ?? '');
    $url = (string) ($attributes['checkout_url'] ?? '');
    if (! preg_match('/^cs_[A-Za-z0-9]+$/D', $id) || ! paymongo_checkout_url_is_valid($url)
        || ($attributes['livemode'] ?? null) !== false
        || ($expectedReference !== null && ($attributes['reference_number'] ?? null) !== $expectedReference)) {
        throw new DomainException('PayMongo response failed test-mode or hosted checkout validation.');
    }

    return ['checkout_session_id' => $id, 'checkout_url' => $url, 'reference' => (string) ($attributes['reference_number'] ?? '')];
}

/** Browser redirects are informational; only the signed, idempotent webhook repository may credit the ledger. */
function paymongo_browser_return_outcome(array $providerSession, string $expectedSessionId, string $expectedReference): string
{
    $data = $providerSession['data'] ?? [];
    $attributes = $data['attributes'] ?? [];
    if (($data['id'] ?? null) !== $expectedSessionId
        || ($attributes['reference_number'] ?? null) !== $expectedReference
        || ($attributes['livemode'] ?? null) !== false) {
        return 'unverified';
    }
    if (($attributes['status'] ?? '') === 'expired') {
        return 'expired';
    }

    return 'pending';
}

function paymongo_verify_webhook_signature(string $raw, string $header, string $secret, ?int $now = null): bool
{
    if ($raw === '' || strlen($raw) > 1048576 || $secret === '') {
        return false;
    }
    $parts = [];
    foreach (explode(',', $header) as $pair) {
        $kv = explode('=', trim($pair), 2);
        if (count($kv) !== 2 || isset($parts[$kv[0]])) {
            return false;
        }
        $parts[$kv[0]] = $kv[1];
    }
    if (! isset($parts['t'], $parts['te']) || ! ctype_digit($parts['t']) || ! preg_match('/^[a-f0-9]{64}$/iD', $parts['te'])) {
        return false;
    }
    $timestamp = (int) $parts['t'];
    $now ??= time();
    if ($timestamp < 1 || abs($now - $timestamp) > 300) {
        return false;
    }

    return hash_equals(hash_hmac('sha256', $parts['t'].'.'.$raw, $secret), strtolower($parts['te']));
}

/** Verifies event facts against an attempt loaded from trusted storage; this never marks a ledger row paid. */
function paymongo_validate_paid_webhook(string $raw, string $signature, string $secret, array $attempt, ?int $now = null): array
{
    if (! paymongo_verify_webhook_signature($raw, $signature, $secret, $now)) {
        throw new DomainException('Invalid PayMongo webhook signature.');
    }
    $event = json_decode($raw, true);
    if (! is_array($event)) {
        throw new DomainException('Malformed PayMongo webhook.');
    }
    $outer = $event['data'] ?? [];
    $eventId = (string) ($outer['id'] ?? '');
    $eventAttrs = $outer['attributes'] ?? [];
    $session = $eventAttrs['data'] ?? [];
    $attributes = $session['attributes'] ?? [];
    if (! preg_match('/^evt_[A-Za-z0-9]+$/D', $eventId)
        || ($eventAttrs['type'] ?? '') !== 'checkout_session.payment.paid'
        || ($eventAttrs['livemode'] ?? null) !== false) {
        throw new DomainException('Unsupported PayMongo event or mode.');
    }
    $sessionId = (string) ($session['id'] ?? '');
    $reference = (string) ($attributes['reference_number'] ?? '');
    $intent = $attributes['payment_intent'] ?? [];
    $intentAttrs = $intent['attributes'] ?? [];
    $payments = $attributes['payments'] ?? [];
    $paid = [];
    if (is_array($payments)) {
        foreach ($payments as $payment) {
            if (($payment['attributes']['status'] ?? '') === 'paid') {
                $paid[] = $payment;
            }
        }
    }
    if (! preg_match('/^cs_[A-Za-z0-9]+$/D', $sessionId) || ! preg_match('/^EVSU-PM-[A-Z0-9-]{10,48}$/D', $reference)
        || $sessionId !== (string) ($attempt['checkout_session_id'] ?? '')
        || $reference !== (string) ($attempt['reference'] ?? '')
        || ! in_array(($attempt['status'] ?? ''), ['pending', 'processing'], true) || ($attempt['assessment_status'] ?? '') !== 'issued'
        || count($paid) !== 1) {
        throw new DomainException('PayMongo event does not match an active issued assessment attempt.');
    }
    $providerPayment = $paid[0];
    $paymentAttrs = $providerPayment['attributes'] ?? [];
    $expected = paymongo_amount_cents((string) ($attempt['amount'] ?? ''));
    $gross = $paymentAttrs['amount'] ?? null;
    $intentAmount = $intentAttrs['amount'] ?? null;
    if (! is_int($gross) || ! is_int($intentAmount) || $gross !== $expected || $intentAmount !== $expected
        || ($paymentAttrs['currency'] ?? '') !== 'PHP' || ($intentAttrs['currency'] ?? '') !== 'PHP'
        || ($paymentAttrs['source']['type'] ?? '') !== 'gcash'
        || ($intentAttrs['status'] ?? '') !== 'succeeded'
        || ! preg_match('/^pi_[A-Za-z0-9]+$/D', (string) ($intent['id'] ?? ''))
        || ! preg_match('/^pay_[A-Za-z0-9]+$/D', (string) ($providerPayment['id'] ?? ''))
        || (array_key_exists('livemode', $paymentAttrs) && $paymentAttrs['livemode'] !== false)) {
        throw new DomainException('PayMongo payment amount, currency, method, or intent validation failed.');
    }

    return [
        'event_id' => $eventId,
        'checkout_session_id' => $sessionId,
        'reference' => $reference,
        'payment_intent_id' => (string) $intent['id'],
        'provider_payment_id' => (string) $providerPayment['id'],
        'amount_cents' => $expected,
        'currency' => 'PHP',
        'method' => 'gcash',
        'payload_sha256' => hash('sha256', $raw),
    ];
}

/**
 * The supplied repository must atomically claim event_id and apply verified facts.
 * A repeated event must return false. Its isolated schema/transaction is a Phase 2 dependency.
 */
function paymongo_dispatch_paid_webhook(string $raw, string $signature, array $attempt, callable $claimAndApply, ?int $now = null): array
{
    $event = paymongo_validate_paid_webhook($raw, $signature, paymongo_config()['webhook_secret'], $attempt, $now);
    $applied = $claimAndApply($event);

    return ['status' => $applied ? 'accepted_for_atomic_application' : 'duplicate', 'event_id' => $event['event_id']];
}

/** Returns a student-owned attempt with the ledger row as its status authority. */
function paymongo_latest_for_assessment(int $assessmentId, int $studentId): ?array
{
    if (! paymongo_test_enabled() || $assessmentId < 1 || $studentId < 1) {
        return null;
    }

    return query("SELECT pay.payment_id,pay.assessment_id,pay.amount,pay.status,pay.created_at,
            ps.local_reference,ps.checkout_session_id,ps.checkout_url,ps.state AS checkout_state,ps.updated_at
        FROM payments pay JOIN paymongo_checkout_sessions ps ON ps.payment_id=pay.payment_id
        JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
        JOIN petitions p ON p.petition_id=fa.petition_id
        WHERE fa.assessment_id=? AND p.student_id=? AND pay.provider='paymongo_test'
        ORDER BY pay.payment_id DESC LIMIT 1", [$assessmentId, $studentId])->fetch() ?: null;
}

function paymongo_owned_checkout(int $paymentId, int $studentId): ?array
{
    if (! paymongo_test_enabled() || $paymentId < 1 || $studentId < 1) {
        return null;
    }

    return query("SELECT pay.payment_id,pay.assessment_id,pay.amount,pay.currency,pay.status,pay.provider_transaction_id,
            pay.idempotency_key,pay.created_at,ps.local_reference,ps.checkout_session_id,ps.checkout_url,
            ps.provider_payment_intent_id,ps.provider_payment_id,ps.request_payload,ps.state AS checkout_state,
            ps.livemode,fa.revision_no,fa.status AS assessment_status,fa.currency AS assessment_currency,
            fa.amount AS assessment_amount,p.student_id,p.group_id,p.petition_id
        FROM payments pay JOIN paymongo_checkout_sessions ps ON ps.payment_id=pay.payment_id
        JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
        JOIN petitions p ON p.petition_id=fa.petition_id
        WHERE pay.payment_id=? AND p.student_id=? AND pay.provider='paymongo_test'", [$paymentId, $studentId])->fetch() ?: null;
}

function paymongo_assessment_return_urls(int $paymentId): array
{
    $base = rtrim(env('APP_URL'), '/');
    $parts = parse_url($base);
    if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        throw new DomainException('The isolated PayMongo app URL must use HTTPS.');
    }
    $return = $base.'/student/paymongo_payment_return.php?payment_id='.$paymentId;

    return [$return, $return];
}

/**
 * Reserves the common ledger row under the assessment lock before calling PayMongo.
 * The same stable key and request are reused for a short unknown-result retry.
 */
function paymongo_start_checkout(int $studentId, int $assessmentId, ?callable $transport = null): array
{
    paymongo_require_test_enabled();
    if ($transport !== null && (PHP_SAPI !== 'cli' || env('APP_ENV') !== 'test')) {
        throw new RuntimeException('Injected checkout transports are limited to isolated CLI tests.');
    }
    if ($studentId < 1 || $assessmentId < 1) {
        throw new DomainException('Assessment not found.');
    }
    require_once __DIR__.'/group_accounting.php';
    $pdo = db();
    $paymentId = 0;
    $reference = '';
    $payload = [];
    $key = '';
    $pdo->beginTransaction();
    try {
        $assessment = query('SELECT fa.assessment_id,fa.revision_no,fa.amount,fa.currency,fa.status,
                p.petition_id,p.group_id,p.student_id,p.subject_id,g.status AS group_status,
                s.subject_code,s.subject_name
            FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
            JOIN petition_groups g ON g.group_id=p.group_id JOIN subjects s ON s.subject_id=p.subject_id
            WHERE fa.assessment_id=? FOR UPDATE', [$assessmentId])->fetch();
        if (! $assessment || (int) $assessment['student_id'] !== $studentId) {
            throw new DomainException('Assessment not found.');
        }
        if (in_array($assessment['group_status'], ['cancelled', 'rejected'], true)) {
            throw new DomainException('This assessment is not payable.');
        }
        $paid = (string) query("SELECT COALESCE(SUM(amount),0) FROM payments
            WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL AND currency='PHP'", [$assessmentId])->fetchColumn();
        $amountCents = paymongo_validate_assessment_context([
            'student_id' => $assessment['student_id'], 'status' => $assessment['status'], 'currency' => $assessment['currency'],
            'amount' => $assessment['amount'], 'verified_paid_amount' => $paid, 'group_status' => $assessment['group_status'],
        ], $studentId, paymongo_config()['currency']);
        $existing = query("SELECT pay.payment_id,pay.amount,pay.status,pay.idempotency_key,pay.created_at,
                ps.local_reference,ps.checkout_session_id,ps.checkout_url,ps.request_payload,ps.state
            FROM payments pay JOIN paymongo_checkout_sessions ps ON ps.payment_id=pay.payment_id
            WHERE pay.assessment_id=? AND pay.provider='paymongo_test' AND pay.status IN ('pending','processing')
            ORDER BY pay.payment_id DESC LIMIT 1 FOR UPDATE", [$assessmentId])->fetch();
        if ($existing) {
            if (money_cents((string) $existing['amount']) !== $amountCents) {
                throw new DomainException('The outstanding amount changed. Reconcile the current attempt before continuing.');
            }
            if ($existing['state'] === 'active' && $existing['checkout_url'] && paymongo_checkout_url_is_valid((string) $existing['checkout_url'])) {
                $pdo->commit();

                return ['payment_id' => (int) $existing['payment_id'], 'checkout_url' => (string) $existing['checkout_url'], 'state' => 'active', 'reused' => true];
            }
            if ($existing['state'] !== 'unknown' || ! $existing['request_payload'] || ! $existing['checkout_session_id'] && (time() - (strtotime((string) $existing['created_at']) ?: 0)) > 86400) {
                $pdo->commit();

                return ['payment_id' => (int) $existing['payment_id'], 'checkout_url' => '', 'state' => 'processing', 'reused' => true];
            }
            if ((time() - (strtotime((string) $existing['created_at']) ?: 0)) > 86400) {
                $pdo->commit();
                throw new DomainException('The provider result is still unresolved. A Cashier review is required before another checkout.');
            }
            $paymentId = (int) $existing['payment_id'];
            $reference = (string) $existing['local_reference'];
            $key = (string) $existing['idempotency_key'];
            $payload = json_decode((string) $existing['request_payload'], true) ?: [];
            if (($payload['data']['attributes']['reference_number'] ?? null) !== $reference
                || (int) ($payload['data']['attributes']['line_items'][0]['amount'] ?? 0) !== $amountCents) {
                $pdo->commit();
                throw new DomainException('The stored checkout request needs reconciliation.');
            }
        } else {
            $other = query("SELECT payment_id FROM payments WHERE assessment_id=? AND status IN ('pending','processing') LIMIT 1 FOR UPDATE", [$assessmentId])->fetchColumn();
            if ($other !== false) {
                throw new DomainException('An existing payment attempt must be resolved before another checkout can start.');
            }
            $key = bin2hex(random_bytes(24));
            $reference = 'EVSU-PM-'.gmdate('Ymd').'-'.strtoupper(bin2hex(random_bytes(6)));
            $success = $cancel = '';
            // Build the URLs after the payment ID exists; APP_URL is validated before commit.
            $appBase = rtrim(env('APP_URL'), '/');
            $urlParts = parse_url($appBase);
            if (! is_array($urlParts) || ($urlParts['scheme'] ?? '') !== 'https' || empty($urlParts['host'])) {
                throw new DomainException('The isolated PayMongo app URL must use HTTPS.');
            }
            query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,idempotency_key,status)
                VALUES (?,?, 'PHP','paymongo_test',NULL,?,'pending')", [$assessmentId, cents_decimal($amountCents), $key]);
            $paymentId = (int) $pdo->lastInsertId();
            [$success,$cancel] = paymongo_assessment_return_urls($paymentId);
            $description = trim((string) $assessment['subject_code'].' — '.(string) $assessment['subject_name'].' assessment');
            $payload = paymongo_checkout_request_payload($amountCents, $reference, $description, $success, $cancel);
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            query("INSERT INTO paymongo_checkout_sessions
                (payment_id,local_reference,amount_cents,currency,request_payload,request_sha256,state,livemode)
                VALUES (?,?,?,'PHP',?,?,'creating',0)", [$paymentId, $reference, $amountCents, $encoded, hash('sha256', $encoded)]);
            audit('paymongo_test_checkout_reserved', null, $paymentId, json_encode(['assessment_id' => $assessmentId, 'amount_cents' => $amountCents, 'currency' => 'PHP'], JSON_THROW_ON_ERROR));
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    try {
        $response = paymongo_api_request('POST', '/v2/checkout_sessions', $payload, $transport, $key);
        $session = paymongo_validate_checkout_response($response, $reference);
        query("UPDATE paymongo_checkout_sessions SET checkout_session_id=?,checkout_url=?,state='active',livemode=0
            WHERE payment_id=? AND state IN ('creating','unknown')", [$session['checkout_session_id'], $session['checkout_url'], $paymentId]);

        return ['payment_id' => $paymentId, 'checkout_url' => $session['checkout_url'], 'state' => 'active', 'reused' => false];
    } catch (Throwable $error) {
        $definitive = $error instanceof PayMongoApiException && $error->httpStatus >= 400 && $error->httpStatus < 500
            && ! in_array($error->httpStatus, [408, 409, 425, 429], true);
        $state = $definitive ? 'failed' : 'unknown';
        $ledger = $definitive ? 'failed' : 'processing';
        query("UPDATE payments SET status=? WHERE payment_id=? AND status IN ('pending','processing')", [$ledger, $paymentId]);
        query("UPDATE paymongo_checkout_sessions SET state=? WHERE payment_id=? AND state IN ('creating','unknown')", [$state, $paymentId]);
        if ($definitive) {
            throw new DomainException('PayMongo did not create the checkout. No payment was recorded.');
        }
        throw new DomainException('The checkout result is unresolved. Do not start another attempt until its status is checked.');
    }
}

/** Retrieves an owned session for display/reconciliation, but never credits the ledger from a redirect. */
function paymongo_reconcile_checkout(int $paymentId, int $studentId, ?callable $transport = null): array
{
    paymongo_require_test_enabled();
    if ($transport !== null && (PHP_SAPI !== 'cli' || env('APP_ENV') !== 'test')) {
        throw new RuntimeException('Injected reconciliation transports are limited to isolated CLI tests.');
    }
    $local = paymongo_owned_checkout($paymentId, $studentId);
    if (! $local) {
        return ['status' => 'not_found'];
    }
    if ($local['status'] === 'paid' && ! empty($local['provider_transaction_id'])) {
        return ['status' => 'paid'];
    }
    if (! $local['checkout_session_id'] || ! in_array($local['checkout_state'], ['active', 'unknown'], true)) {
        return ['status' => 'pending'];
    }
    $response = paymongo_api_request('GET', '/v1/checkout_sessions/'.rawurlencode((string) $local['checkout_session_id']), null, $transport);
    $data = $response['data'] ?? [];
    $attrs = $data['attributes'] ?? [];
    if (($data['id'] ?? null) !== $local['checkout_session_id']
        || ($attrs['reference_number'] ?? null) !== $local['local_reference']
        || ($attrs['livemode'] ?? null) !== false) {
        return ['status' => 'unverified'];
    }
    if (($attrs['status'] ?? '') === 'expired') {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            query('SELECT assessment_id FROM fee_assessments WHERE assessment_id=? FOR UPDATE', [(int) $local['assessment_id']]);
            query("UPDATE paymongo_checkout_sessions SET state='expired' WHERE payment_id=? AND state IN ('active','unknown')", [$paymentId]);
            query("UPDATE payments SET status='cancelled' WHERE payment_id=? AND provider='paymongo_test' AND status IN ('pending','processing')", [$paymentId]);
            $pdo->commit();

            return ['status' => 'expired'];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            } throw $error;
        }
    }

    return ['status' => 'pending'];
}

/** Signed test-mode webhook transaction. Invalid signed events are recorded as rejected where possible. */
function paymongo_process_webhook(string $raw, string $signature, ?int $now = null): array
{
    $config = paymongo_config();
    if (! $config['configured'] || ! paymongo_verify_webhook_signature($raw, $signature, $config['webhook_secret'], $now)) {
        return ['status' => 'invalid_signature'];
    }
    if (! paymongo_database_ready()) {
        return ['status' => 'unavailable'];
    }
    $event = json_decode($raw, true);
    if (! is_array($event) || ! is_array($event['data'] ?? null)
        || ! is_array($event['data']['attributes'] ?? null)
        || ! is_array($event['data']['attributes']['data'] ?? null)
        || ! is_array($event['data']['attributes']['data']['attributes'] ?? null)) {
        return ['status' => 'malformed'];
    }
    $outer = $event['data'];
    $eventId = (string) ($outer['id'] ?? '');
    $attrs = $outer['attributes'];
    $eventType = (string) ($attrs['type'] ?? '');
    $session = $attrs['data'];
    $sessionAttrs = $session['attributes'];
    $reference = (string) ($sessionAttrs['reference_number'] ?? '');
    $sessionId = (string) ($session['id'] ?? '');
    if (! preg_match('/^evt_[A-Za-z0-9]+$/D', $eventId)) {
        return ['status' => 'malformed'];
    }
    if ($eventType !== 'checkout_session.payment.paid' || ($attrs['livemode'] ?? null) !== false) {
        return ['status' => 'ignored'];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $identity = query('SELECT pay.payment_id,pay.assessment_id FROM paymongo_checkout_sessions ps JOIN payments pay ON pay.payment_id=ps.payment_id
            WHERE ps.local_reference=?', [$reference])->fetch();
        if ($identity) {
            query('SELECT assessment_id FROM fee_assessments WHERE assessment_id=? FOR UPDATE', [(int) $identity['assessment_id']]);
        }
        $attempt = query('SELECT pay.payment_id,pay.assessment_id,pay.amount,pay.currency,pay.status,
                ps.local_reference,ps.checkout_session_id,ps.state AS checkout_state,
                fa.amount AS assessment_amount,fa.currency AS assessment_currency,fa.status AS assessment_status,
                fa.revision_no,p.student_id,p.petition_id
            FROM paymongo_checkout_sessions ps JOIN payments pay ON pay.payment_id=ps.payment_id
            JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
            JOIN petitions p ON p.petition_id=fa.petition_id
            WHERE ps.local_reference=? FOR UPDATE', [$reference])->fetch();
        $paymentId = $attempt ? (int) $attempt['payment_id'] : null;
        $insert = query("INSERT IGNORE INTO paymongo_webhook_events
            (webhook_event_id,payment_id,event_type,payload_sha256,processing_status,received_at)
            VALUES (?,?,?,?, 'received',UTC_TIMESTAMP())", [$eventId, $paymentId, $eventType, hash('sha256', $raw)]);
        if ($insert->rowCount() === 0) {
            // This transaction may have started before a concurrent delivery committed.
            // A locking read sees the winning event row instead of a stale RR snapshot.
            $knownHash = (string) query('SELECT payload_sha256 FROM paymongo_webhook_events WHERE webhook_event_id=? FOR UPDATE', [$eventId])->fetchColumn();
            $pdo->commit();

            return ['status' => hash_equals($knownHash, hash('sha256', $raw)) ? 'duplicate' : 'event_id_conflict'];
        }
        $reject = static function (string $reason) use ($pdo, $eventId): array {
            query("UPDATE paymongo_webhook_events SET processing_status='rejected',rejection_code=?,processed_at=UTC_TIMESTAMP() WHERE webhook_event_id=?", [$reason, $eventId]);
            $pdo->commit();

            return ['status' => 'rejected'];
        };
        if (! $attempt) {
            return $reject('unknown_reference');
        }
        if ($attempt['checkout_session_id'] !== $sessionId || ! in_array($attempt['checkout_state'], ['active', 'unknown'], true)) {
            return $reject('session_mismatch');
        }
        try {
            $facts = paymongo_validate_paid_webhook($raw, $signature, $config['webhook_secret'], [
                'checkout_session_id' => $attempt['checkout_session_id'], 'reference' => $attempt['local_reference'],
                'amount' => $attempt['amount'], 'status' => $attempt['status'], 'assessment_status' => $attempt['assessment_status'],
            ], $now);
        } catch (DomainException) {
            return $reject('provider_validation');
        }
        query('SELECT assessment_id FROM fee_assessments WHERE assessment_id=? FOR UPDATE', [(int) $attempt['assessment_id']]);
        $paidCents = money_cents((string) query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL AND currency='PHP'", [(int) $attempt['assessment_id']])->fetchColumn());
        $expected = money_cents((string) $attempt['assessment_amount']) - $paidCents;
        if ($attempt['assessment_currency'] !== 'PHP' || $attempt['assessment_status'] !== 'issued' || $expected !== $facts['amount_cents']) {
            return $reject('balance_changed');
        }
        $updated = query("UPDATE payments SET provider_transaction_id=?,status='paid',paid_at=UTC_TIMESTAMP(),verified_at=UTC_TIMESTAMP()
            WHERE payment_id=? AND provider='paymongo_test' AND currency='PHP' AND status IN ('pending','processing')",
            [$facts['provider_payment_id'], $paymentId]);
        if ($updated->rowCount() !== 1) {
            return $reject('ledger_race');
        }
        query("UPDATE paymongo_checkout_sessions SET provider_payment_intent_id=?,provider_payment_id=?,state='paid',livemode=0 WHERE payment_id=?",
            [$facts['payment_intent_id'], $facts['provider_payment_id'], $paymentId]);
        $confirmation = 'PAYMONGO-TEST-'.gmdate('Ymd').'-'.strtoupper(bin2hex(random_bytes(5)));
        query("INSERT INTO payment_confirmations (payment_id,student_id,confirmation_reference,amount,currency,payment_method,paid_at)
            VALUES (?,?,?,?,'PHP','gcash_test',UTC_TIMESTAMP())", [$paymentId, (int) $attempt['student_id'], $confirmation, cents_decimal($facts['amount_cents'])]);
        query("UPDATE paymongo_webhook_events SET processing_status='verified',processed_at=UTC_TIMESTAMP() WHERE webhook_event_id=?", [$eventId]);
        audit('paymongo_test_payment_verified', null, $paymentId, json_encode(['event_id' => $eventId, 'amount_cents' => $facts['amount_cents'], 'currency' => 'PHP'], JSON_THROW_ON_ERROR));
        $pdo->commit();

        return ['status' => 'paid', 'payment_id' => $paymentId];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function paymongo_payment_confirmation(int $paymentId,int $studentId): ?array
{
    if (! paymongo_test_enabled() || $paymentId < 1 || $studentId < 1) {
        return null;
    }

    return query("SELECT pc.confirmation_id,pc.confirmation_reference,pc.amount,pc.currency,pc.payment_method,pc.paid_at,
            pay.payment_id,pay.provider_transaction_id,p.reference_no,s.subject_code,s.subject_name,
            st.student_id,st.student_number,st.first_name,st.last_name
        FROM payment_confirmations pc JOIN payments pay ON pay.payment_id=pc.payment_id
        JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id JOIN petitions p ON p.petition_id=fa.petition_id
        JOIN students st ON st.student_id=pc.student_id JOIN subjects s ON s.subject_id=p.subject_id
        WHERE pc.payment_id=? AND pc.student_id=? AND p.student_id=? AND pay.provider='paymongo_test'
          AND pay.status='paid' AND pay.verified_at IS NOT NULL AND pay.currency='PHP' AND fa.status='issued'",
        [$paymentId, $studentId, $studentId])->fetch() ?: null;
}
