<?php

declare(strict_types=1);

function check(bool $condition, string $name): void
{
    if (! $condition) {
        fwrite(STDERR, "FAIL: {$name}\n");
        exit(1);
    }
    echo "PASS: {$name}\n";
}
function throws(callable $action, string $name): void
{
    try {
        $action();
    } catch (Throwable) {
        echo "PASS: {$name}\n";

        return;
    }
    check(false, $name);
}

putenv('PAYMONGO_ENABLED=false');
putenv('PAYMONGO_MODE=test');
putenv('PAYMONGO_LIVE_PAYMENTS_ENABLED=false');
putenv('PAYMONGO_TEST_API_REQUESTS_ENABLED=false');
putenv('APP_ENV=test');
putenv('DB_DATABASE=evsu_paymongo_test_a1b2c3d4e5');
putenv('PAYMONGO_TEST_DATABASE=evsu_paymongo_test_a1b2c3d4e5');
putenv('PAYMONGO_SECRET_KEY=');
putenv('PAYMONGO_WEBHOOK_SECRET=');
require_once dirname(__DIR__).'/app/paymongo.php';
check(! paymongo_config()['enabled'], 'PayMongo disabled when configuration is empty');
check(paymongo_database_name_is_allowed('evsu_paymongo_test_a1b2c3d4e5', 'evsu_paymongo_test_a1b2c3d4e5'), 'exact isolated database identity is accepted');
check(! paymongo_database_name_is_allowed('evsu_petition_system', 'evsu_paymongo_test_a1b2c3d4e5'), 'institutional database identity is rejected');
check(! paymongo_database_name_is_allowed('evsu_phase9_3_demo_a73a36f127', 'evsu_phase9_3_demo_a73a36f127'), 'historical demo identity is rejected');
check(! paymongo_database_name_is_allowed('evsu_paymongo_test_a1b2c3d4e6', 'evsu_paymongo_test_a1b2c3d4e5'), 'database-name mismatch is rejected');
check(! paymongo_database_name_is_allowed('evsu_paymongo_test_A1B2C3D4E5', 'evsu_paymongo_test_A1B2C3D4E5'), 'noncanonical isolated database names are rejected');
check(paymongo_runtime_grant_is_dml_only('GRANT SELECT, INSERT, UPDATE, DELETE ON `evsu_paymongo_test_a1b2c3d4e5`.* TO `runtime`@`localhost`'), 'scoped DML-only runtime grant is accepted');
check(! paymongo_runtime_grant_is_dml_only('GRANT ALL PRIVILEGES ON `evsu_paymongo_test_a1b2c3d4e5`.* TO `runtime`@`localhost`'), 'runtime ALL PRIVILEGES grant is rejected');
check(! paymongo_runtime_grant_is_dml_only('GRANT SELECT ON *.* TO `runtime`@`localhost`'), 'global runtime grant is rejected');

putenv('PAYMONGO_ENABLED=true');
putenv('PAYMONGO_TEST_DATABASE=evsu_paymongo_test_a1b2c3d4e5');
putenv('DB_DATABASE=evsu_paymongo_test_a1b2c3d4e5');
putenv('PAYMONGO_SECRET_KEY=sk_test_synthetic_only');
putenv('PAYMONGO_WEBHOOK_SECRET=synthetic_webhook_secret');
check(paymongo_config()['enabled'] && paymongo_config()['mode'] === 'test', 'synthetic test configuration is accepted');
throws(static fn () => paymongo_api_request('GET', '/v2/checkout_sessions/cs_Synthetic123'), 'provider network requests remain disabled by default');
putenv('PAYMONGO_CURRENCY=USD');
check(! paymongo_config()['enabled'], 'non-PHP configured currency is rejected');
putenv('PAYMONGO_CURRENCY=PHP');
putenv('APP_ENV=local');
check(! paymongo_config()['enabled'], 'non-test application environment is rejected');
putenv('APP_ENV=test');
putenv('PAYMONGO_LIVE_PAYMENTS_ENABLED=true');
check(! paymongo_config()['enabled'], 'live-payment switch disables PayMongo');
putenv('PAYMONGO_LIVE_PAYMENTS_ENABLED=false');
putenv('PAYMONGO_MODE=live');
check(! paymongo_config()['enabled'], 'live mode is rejected');
putenv('PAYMONGO_MODE=test');
putenv('PAYMONGO_SECRET_KEY=sk_live_synthetic_only');
check(! paymongo_config()['enabled'], 'live-key prefix is rejected');
putenv('PAYMONGO_SECRET_KEY=sk_test_synthetic_only');

check(paymongo_amount_cents('1383.04') === 138304, 'decimal amount converts exactly to centavos');
throws(static fn () => paymongo_amount_cents('1.001'), 'amount precision beyond centavos is rejected');
$payload = paymongo_checkout_request_payload(138304, 'EVSU-PM-20261209-ABCDEF012345', 'Assessment ABC', 'https://portal.example.test/return', 'https://portal.example.test/cancel');
$attrs = $payload['data']['attributes'];
check($attrs['line_items'][0]['amount'] === 138304 && $attrs['line_items'][0]['currency'] === 'PHP', 'checkout preserves exact amount and PHP currency');
check($attrs['payment_method_types'] === ['gcash'] && $attrs['send_email_receipt'] === false, 'checkout is hosted GCash only without provider email receipt');
throws(static fn () => paymongo_checkout_request_payload(100, 'EVSU-PM-20261209-ABCDEF012345', 'A', 'http://portal.test/return', 'https://portal.test/cancel'), 'non-HTTPS return URL is rejected');

$assessment = ['student_id' => 17, 'status' => 'issued', 'currency' => 'PHP', 'amount' => '100.00', 'verified_paid_amount' => '12.34'];
check(paymongo_validate_assessment_context($assessment, 17) === 8766, 'owned issued assessment returns exact outstanding cents');
throws(static fn () => paymongo_validate_assessment_context($assessment, 18), 'assessment owned by another student is rejected');
$assessment['status'] = 'draft';
throws(static fn () => paymongo_validate_assessment_context($assessment, 17), 'unissued assessment is rejected');
$assessment['status'] = 'issued';
$assessment['currency'] = 'USD';
throws(static fn () => paymongo_validate_assessment_context($assessment, 17), 'non-PHP assessment is rejected');

$captured = null;
$response = paymongo_api_request('POST', '/v2/checkout_sessions', $payload, static function ($method, $path, $body, $headers, $secret) use (&$captured): array {
    $captured = [$method, $path, $body, $headers, $secret];

    return ['status' => 200, 'body' => '{"data":{"id":"cs_Synthetic123","attributes":{"checkout_url":"https://checkout.paymongo.com/cs_Synthetic123","livemode":false}}}'];
}, 'synthetic_idempotency_key_0001');
check($response['data']['id'] === 'cs_Synthetic123', 'mock HTTP response is parsed');
check($captured[1] === '/v2/checkout_sessions' && $captured[4] === 'sk_test_synthetic_only', 'mock transport captures synthetic key only');
check(in_array('Idempotency-Key: synthetic_idempotency_key_0001', $captured[3], true), 'stable request idempotency header is prepared');
$retrievedPath = '';
$retrieved = paymongo_api_request('GET', '/v1/checkout_sessions/cs_Synthetic123', null, static function ($method, $path, $body, $headers, $secret) use (&$retrievedPath): array {
    $retrievedPath = $path;

    return ['status' => 200, 'body' => '{"data":{"id":"cs_Synthetic123","attributes":{"checkout_url":"https://checkout.paymongo.com/cs_Synthetic123","livemode":false,"status":"active"}}}'];
});
check($retrievedPath === '/v1/checkout_sessions/cs_Synthetic123' && $retrieved['data']['attributes']['status'] === 'active', 'checkout retrieval uses the documented v1 resource path');
throws(static fn () => paymongo_api_request('GET', '/v2/checkout_sessions/cs_Synthetic123', null, static fn () => ['status' => 200, 'body' => '{}']), 'undocumented v2 checkout retrieval path is rejected');
check(paymongo_validate_checkout_response($response)['checkout_url'] === 'https://checkout.paymongo.com/cs_Synthetic123', 'official hosted checkout URL is accepted');
throws(static fn () => paymongo_validate_checkout_response($response, 'EVSU-PM-20261209-OTHER123456'), 'checkout response reference mismatch is rejected');
throws(static fn () => paymongo_validate_checkout_response(['data' => ['id' => 'cs_Evil', 'attributes' => ['checkout_url' => 'https://evil.test/pay', 'livemode' => false]]]), 'untrusted checkout host is rejected');
throws(static fn () => paymongo_api_request('POST', '/v2/checkout_sessions', null, static fn () => ['status' => 500, 'body' => '{}']), 'provider error status is surfaced to caller');
$returnedSession = ['data' => ['id' => 'cs_Synthetic123', 'attributes' => ['reference_number' => 'EVSU-PM-20261209-ABCDEF012345', 'livemode' => false, 'status' => 'paid']]];
check(paymongo_browser_return_outcome($returnedSession, 'cs_Synthetic123', 'EVSU-PM-20261209-ABCDEF012345') === 'pending', 'browser return cannot mark a payment paid');
check(paymongo_browser_return_outcome($returnedSession, 'cs_Other', 'EVSU-PM-20261209-ABCDEF012345') === 'unverified', 'browser return session mismatch remains unverified');

$event = ['data' => ['id' => 'evt_Synthetic123', 'attributes' => [
    'type' => 'checkout_session.payment.paid', 'livemode' => false,
    'data' => ['id' => 'cs_Synthetic123', 'attributes' => [
        'reference_number' => 'EVSU-PM-20261209-ABCDEF012345',
        'payment_intent' => ['id' => 'pi_Synthetic123', 'attributes' => ['status' => 'succeeded', 'amount' => 138304, 'currency' => 'PHP']],
        'payments' => [['id' => 'pay_Synthetic123', 'attributes' => ['status' => 'paid', 'amount' => 138304, 'currency' => 'PHP', 'source' => ['type' => 'gcash'], 'livemode' => false]]],
    ]],
]]];
$raw = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$now = 1796774400;
$timestamp = (string) $now;
$signature = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$raw, 'synthetic_webhook_secret');
check(paymongo_verify_webhook_signature($raw, $signature, 'synthetic_webhook_secret', $now), 'valid raw-body signature accepted');
check(! paymongo_verify_webhook_signature($raw.' ', $signature, 'synthetic_webhook_secret', $now), 'tampered raw body rejected');
check(! paymongo_verify_webhook_signature($raw, $signature, 'synthetic_webhook_secret', $now + 301), 'stale timestamp rejected');
check(! paymongo_verify_webhook_signature($raw, 't='.$timestamp.',te='.str_repeat('a', 64), 'synthetic_webhook_secret', $now), 'invalid signature rejected');
$attempt = ['checkout_session_id' => 'cs_Synthetic123', 'reference' => 'EVSU-PM-20261209-ABCDEF012345', 'amount' => '1383.04', 'status' => 'pending', 'assessment_status' => 'issued'];
$facts = paymongo_validate_paid_webhook($raw, $signature, 'synthetic_webhook_secret', $attempt, $now);
check($facts['event_id'] === 'evt_Synthetic123' && $facts['amount_cents'] === 138304 && $facts['method'] === 'gcash', 'signed event produces exact validated facts');
$calls = 0;
$dispatch1 = paymongo_dispatch_paid_webhook($raw, $signature, $attempt, static function (array $facts) use (&$calls): bool {
    $calls++;

    return true;
}, $now);
$dispatch2 = paymongo_dispatch_paid_webhook($raw, $signature, $attempt, static function (array $facts) use (&$calls): bool {
    $calls++;

    return false;
}, $now);
check($dispatch1['status'] === 'accepted_for_atomic_application' && $dispatch2['status'] === 'duplicate' && $calls === 2, 'event-store callback defines idempotency result without writing a database here');
$badAttempt = $attempt;
$badAttempt['amount'] = '1383.05';
throws(static fn () => paymongo_validate_paid_webhook($raw, $signature, 'synthetic_webhook_secret', $badAttempt, $now), 'mismatched amount is rejected');
$badEvent = $event;
$badEvent['data']['attributes']['livemode'] = true;
$badRaw = json_encode($badEvent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$badSig = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$badRaw, 'synthetic_webhook_secret');
throws(static fn () => paymongo_validate_paid_webhook($badRaw, $badSig, 'synthetic_webhook_secret', $attempt, $now), 'live-mode webhook event is rejected');
$badEvent = $event;
$badEvent['data']['attributes']['data']['attributes']['payments'][0]['attributes']['source']['type'] = 'card';
$badRaw = json_encode($badEvent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$badSig = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$badRaw, 'synthetic_webhook_secret');
throws(static fn () => paymongo_validate_paid_webhook($badRaw, $badSig, 'synthetic_webhook_secret', $attempt, $now), 'non-GCash payment is rejected');
$badEvent = $event;
$badEvent['data']['attributes']['data']['attributes']['payments'][0]['attributes']['currency'] = 'USD';
$badRaw = json_encode($badEvent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$badSig = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$badRaw, 'synthetic_webhook_secret');
throws(static fn () => paymongo_validate_paid_webhook($badRaw, $badSig, 'synthetic_webhook_secret', $attempt, $now), 'incorrect webhook currency is rejected');
$badEvent = $event;
$badEvent['data']['attributes']['data']['attributes']['payment_intent']['attributes']['amount']++;
$badRaw = json_encode($badEvent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$badSig = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$badRaw, 'synthetic_webhook_secret');
throws(static fn () => paymongo_validate_paid_webhook($badRaw, $badSig, 'synthetic_webhook_secret', $attempt, $now), 'incorrect intent amount is rejected');
throws(static fn () => paymongo_validate_paid_webhook('[]', 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.[]', 'synthetic_webhook_secret'), 'synthetic_webhook_secret', $attempt, $now), 'malformed signed webhook is rejected');
echo "PASS: PayMongo adapter synthetic contract suite complete\n";
