<?php

namespace Tests\Feature;

use App\Services\MayaSandboxGateway;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MayaSandboxIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.maya.enabled' => true,
            'services.maya.mode' => 'sandbox',
            'services.maya.live_enabled' => false,
            'services.maya.public_key' => 'pk-test-only',
            'services.maya.secret_key' => 'sk-test-only',
            'services.maya.service_secret' => str_repeat('s', 48),
            'services.maya.return_url' => 'http://127.0.0.1:8120/student/maya_return.php',
            'database.connections.maya_attempts.database' => ':memory:',
        ]);
        DB::purge('maya_attempts');
        Artisan::call('migrate:fresh', [
            '--database' => 'maya_attempts',
            '--path' => 'database/migrations',
            '--force' => true,
        ]);
    }

    public function test_signed_checkout_creates_one_sandbox_attempt_and_returns_signed_response(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://pg-sandbox.paymaya.com/checkout/v1/checkouts' => Http::response([
            'checkoutId' => 'maya-checkout-123',
            'redirectUrl' => 'https://payments-web-sandbox.paymaya.com/checkout/123',
        ], 200)]);

        $body = json_encode($this->validPayload(), JSON_THROW_ON_ERROR);
        $response = $this->signedRequest('POST', '/api/internal/maya/checkouts', $body);

        $response->assertCreated()->assertJsonPath('checkout_id', 'maya-checkout-123')
            ->assertJsonPath('status', 'pending');
        $this->assertDatabaseHas('maya_sandbox_attempts', [
            'request_reference_number' => $response->json('reference'),
            'amount_cents' => 125050,
            'currency' => 'PHP',
            'status' => 'pending',
        ], 'maya_attempts');
        $signedResponse = $response->headers->get('X-EVSU-Response-Signature');
        $responseBody = $response->getContent();
        $responseTimestamp = $response->headers->get('X-EVSU-Timestamp');
        $this->assertSame(hash_hmac('sha256', $responseTimestamp."\n".$response->headers->get('X-EVSU-Nonce')."\n".$responseBody, str_repeat('s', 48)), $signedResponse);
    }

    public function test_unsigned_and_replayed_service_requests_are_rejected(): void
    {
        $this->postJson('/api/internal/maya/checkouts', $this->validPayload())->assertUnauthorized();

        Http::preventStrayRequests();
        Http::fake(['https://pg-sandbox.paymaya.com/checkout/v1/checkouts' => Http::response([
            'checkoutId' => 'maya-checkout-replay',
            'redirectUrl' => 'https://payments-web-sandbox.paymaya.com/checkout/123',
        ], 200)]);
        $nonce = bin2hex(random_bytes(16));
        $body = json_encode($this->validPayload(), JSON_THROW_ON_ERROR);
        $this->signedRequest('POST', '/api/internal/maya/checkouts', $body, $nonce)->assertCreated();
        $this->signedRequest('POST', '/api/internal/maya/checkouts', $body, $nonce)->assertConflict();
    }

    public function test_payment_details_mismatch_never_marks_attempt_paid(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://pg-sandbox.paymaya.com/checkout/v1/checkouts' => Http::response([
                'checkoutId' => 'maya-checkout-mismatch',
                'redirectUrl' => 'https://payments-web-sandbox.paymaya.com/checkout/456',
            ], 200),
            'https://pg-sandbox.paymaya.com/payments/v1/payments/maya-checkout-mismatch' => Http::response([
                'id' => 'maya-checkout-mismatch',
                'paymentStatus' => 'PAYMENT_SUCCESS',
                'requestReferenceNumber' => 'WRONG-REFERENCE',
                'totalAmount' => ['value' => '1250.50', 'currency' => 'PHP'],
            ], 200),
        ]);

        $created = $this->signedRequest('POST', '/api/internal/maya/checkouts', json_encode($this->validPayload(), JSON_THROW_ON_ERROR));
        $created->assertCreated();
        $reference = $created->json('reference');
        $path = '/api/internal/maya/attempts/'.$reference.'/reconcile?student_id=22';
        $reconciled = $this->signedRequest('POST', $path, '');

        $reconciled->assertOk()->assertJsonPath('status', 'reconciliation_required');
        $this->assertDatabaseHas('maya_sandbox_attempts', [
            'request_reference_number' => $reference,
            'status' => 'reconciliation_required',
        ], 'maya_attempts');
    }

    public function test_provider_decline_is_not_recorded_as_a_paid_attempt(): void
    {
        Http::preventStrayRequests();
        $providerReference = '';
        Http::fake(function ($request) use (&$providerReference) {
            if (str_ends_with($request->url(), '/checkout/v1/checkouts')) {
                $providerReference = (string) $request['requestReferenceNumber'];

                return Http::response([
                    'checkoutId' => 'maya-checkout-declined',
                    'redirectUrl' => 'https://payments-web-sandbox.maya.ph/checkout/declined',
                ], 200);
            }

            return Http::response([
                'id' => 'maya-checkout-declined',
                'status' => 'PAYMENT_FAILED',
                'requestReferenceNumber' => $providerReference,
                'amount' => '1250.50',
                'currency' => 'PHP',
                'isPaid' => false,
            ], 200);
        });

        $created = $this->signedRequest('POST', '/api/internal/maya/checkouts', json_encode($this->validPayload(), JSON_THROW_ON_ERROR));
        $created->assertCreated();
        $reference = $created->json('reference');
        $path = '/api/internal/maya/attempts/'.$reference.'/reconcile?student_id=22';
        $reconciled = $this->signedRequest('POST', $path, '');

        $reconciled->assertOk()->assertJsonPath('status', 'failed');
        $this->assertDatabaseHas('maya_sandbox_attempts', [
            'request_reference_number' => $reference,
            'status' => 'failed',
            'provider_status' => 'PAYMENT_FAILED',
            'provider_transaction_id' => null,
            'paid_at' => null,
        ], 'maya_attempts');
    }

    public function test_provider_decline_with_mismatched_reference_remains_locked_for_reconciliation(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://pg-sandbox.paymaya.com/checkout/v1/checkouts' => Http::response([
                'checkoutId' => 'maya-checkout-declined-mismatch',
                'redirectUrl' => 'https://payments-web-sandbox.maya.ph/checkout/declined-mismatch',
            ], 200),
            'https://pg-sandbox.paymaya.com/payments/v1/payments/maya-checkout-declined-mismatch' => Http::response([
                'id' => 'maya-checkout-declined-mismatch',
                'status' => 'PAYMENT_FAILED',
                'requestReferenceNumber' => 'WRONG-REFERENCE',
                'amount' => '1250.50',
                'currency' => 'PHP',
            ], 200),
        ]);

        $created = $this->signedRequest('POST', '/api/internal/maya/checkouts', json_encode($this->validPayload(), JSON_THROW_ON_ERROR));
        $created->assertCreated();
        $reference = $created->json('reference');
        $reconciled = $this->signedRequest('POST', '/api/internal/maya/attempts/'.$reference.'/reconcile?student_id=22', '');

        $reconciled->assertOk()->assertJsonPath('status', 'reconciliation_required');
        $this->assertDatabaseHas('maya_sandbox_attempts', [
            'request_reference_number' => $reference,
            'status' => 'reconciliation_required',
            'provider_status' => 'PAYMENT_FAILED',
        ], 'maya_attempts');
    }

    public function test_amount_mismatch_never_marks_attempt_paid(): void
    {
        Http::preventStrayRequests();
        $providerReference = '';
        Http::fake(function ($request) use (&$providerReference) {
            if (str_ends_with($request->url(), '/checkout/v1/checkouts')) {
                $providerReference = (string) $request['requestReferenceNumber'];

                return Http::response([
                    'checkoutId' => 'maya-checkout-amount-mismatch',
                    'redirectUrl' => 'https://payments-web-sandbox.maya.ph/checkout/amount-mismatch',
                ], 200);
            }

            return Http::response([
                'id' => 'maya-checkout-amount-mismatch',
                'status' => 'PAYMENT_SUCCESS',
                'requestReferenceNumber' => $providerReference,
                'amount' => '1250.51',
                'currency' => 'PHP',
                'isPaid' => true,
            ], 200);
        });

        $created = $this->signedRequest('POST', '/api/internal/maya/checkouts', json_encode($this->validPayload(), JSON_THROW_ON_ERROR));
        $created->assertCreated();
        $reference = $created->json('reference');
        $path = '/api/internal/maya/attempts/'.$reference.'/reconcile?student_id=22';
        $reconciled = $this->signedRequest('POST', $path, '');

        $reconciled->assertOk()->assertJsonPath('status', 'reconciliation_required');
        $this->assertDatabaseHas('maya_sandbox_attempts', [
            'request_reference_number' => $reference,
            'status' => 'reconciliation_required',
            'provider_transaction_id' => null,
            'paid_at' => null,
        ], 'maya_attempts');
    }

    public function test_maya_payment_details_response_shape_is_reconciled_exactly(): void
    {
        Http::preventStrayRequests();
        $providerReference = '';
        Http::fake(function ($request) use (&$providerReference) {
            if (str_ends_with($request->url(), '/checkout/v1/checkouts')) {
                $providerReference = (string) $request['requestReferenceNumber'];

                return Http::response([
                    'checkoutId' => 'maya-checkout-payment-details',
                    'redirectUrl' => 'https://payments-web-sandbox.maya.ph/checkout/789',
                ], 200);
            }

            return Http::response([
                'id' => 'maya-checkout-payment-details',
                'status' => 'PAYMENT_SUCCESS',
                'requestReferenceNumber' => $providerReference,
                'amount' => '1250.50',
                'currency' => 'PHP',
                'isPaid' => true,
            ], 200);
        });

        $payload = $this->validPayload();
        $created = $this->signedRequest('POST', '/api/internal/maya/checkouts', json_encode($payload, JSON_THROW_ON_ERROR));
        $created->assertCreated();
        $reference = $created->json('reference');

        $path = '/api/internal/maya/attempts/'.$reference.'/reconcile?student_id=22';
        $reconciled = $this->signedRequest('POST', $path, '');

        $reconciled->assertOk()->assertJsonPath('status', 'paid')
            ->assertJsonPath('checkout_id', 'maya-checkout-payment-details');
        $this->assertDatabaseHas('maya_sandbox_attempts', [
            'request_reference_number' => $reference,
            'amount_cents' => 125050,
            'currency' => 'PHP',
            'provider_status' => 'PAYMENT_SUCCESS',
            'provider_transaction_id' => 'maya-checkout-payment-details',
            'status' => 'paid',
        ], 'maya_attempts');
    }

    public function test_wrong_currency_is_rejected_before_any_provider_request(): void
    {
        Http::preventStrayRequests();
        $payload = $this->validPayload();
        $payload['currency'] = 'USD';
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->signedRequest('POST', '/api/internal/maya/checkouts', $body)->assertUnprocessable();
        $this->assertSame(0, DB::connection('maya_attempts')->table('maya_sandbox_attempts')->count());
    }

    public function test_only_exact_maya_sandbox_checkout_hosts_are_trusted(): void
    {
        $gateway = app(MayaSandboxGateway::class);
        $validator = new \ReflectionMethod($gateway, 'isTrustedCheckoutUrl');
        $validator->setAccessible(true);

        foreach (['payments-web-sandbox.paymaya.com', 'payments-web-sandbox.maya.ph'] as $host) {
            $this->assertTrue($validator->invoke($gateway, 'https://'.$host.'/checkout/test'));
        }
        foreach (['payments-web-sandbox.maya.ph.attacker.example', 'payments.maya.ph', 'payments-web-sandbox.paymaya.com.evil'] as $host) {
            $this->assertFalse($validator->invoke($gateway, 'https://'.$host.'/checkout/test'));
        }
        $this->assertFalse($validator->invoke($gateway, 'http://payments-web-sandbox.maya.ph/checkout/test'));
    }

    private function validPayload(): array
    {
        return [
            'student_id' => 22,
            'assessment_id' => 16,
            'group_id' => 45,
            'petition_id' => 39,
            'assessment_revision' => 1,
            'amount_cents' => 125050,
            'currency' => 'PHP',
        ];
    }

    private function signedRequest(string $method, string $path, string $body, ?string $nonce = null): TestResponse
    {
        $nonce ??= bin2hex(random_bytes(16));
        $timestamp = (string) now()->timestamp;
        $message = $method."\n".$path."\n".$timestamp."\n".$nonce."\n".$body;
        $signature = hash_hmac('sha256', $message, (string) config('services.maya.service_secret'));

        return $this->call($method, $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_EVSU_TIMESTAMP' => $timestamp,
            'HTTP_X_EVSU_NONCE' => $nonce,
            'HTTP_X_EVSU_SIGNATURE' => $signature,
        ], $body);
    }
}
