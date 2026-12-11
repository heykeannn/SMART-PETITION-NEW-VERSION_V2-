<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class MayaWebhookTest extends TestCase
{
    private OpenSSLAsymmetricKey $privateKey;

    private string $checkoutId = '11111111-2222-4333-8444-555555555555';

    private string $reference = 'EVSUM-AAAAAAAAAAAAAAAAAAAAAAAA';

    protected function setUp(): void
    {
        parent::setUp();
        $this->privateKey = openssl_pkey_new(['private_key_bits' => 2048]);
        $publicKey = openssl_pkey_get_details($this->privateKey)['key'];
        config([
            'services.maya.enabled' => true,
            'services.maya.mode' => 'sandbox',
            'services.maya.live_enabled' => false,
            'services.maya.public_key' => 'pk-test-only',
            'services.maya.secret_key' => 'sk-test-only',
            'services.maya.service_secret' => str_repeat('s', 48),
            'services.maya.return_url' => 'http://127.0.0.1:8120/student/maya_return.php',
            'services.maya.webhook_sandbox_public_keys' => [$publicKey],
            'database.connections.maya_attempts.database' => ':memory:',
        ]);
        DB::purge('maya_attempts');
        Artisan::call('migrate:fresh', [
            '--database' => 'maya_attempts',
            '--path' => 'database/migrations',
            '--force' => true,
        ]);
        DB::connection('maya_attempts')->table('maya_sandbox_attempts')->insert([
            'request_reference_number' => $this->reference,
            'student_id' => 22,
            'assessment_id' => 33,
            'group_id' => 44,
            'petition_id' => 55,
            'assessment_revision' => 1,
            'amount_cents' => 1250,
            'currency' => 'PHP',
            'status' => 'pending',
            'checkout_id' => $this->checkoutId,
            'active_key' => '22:33',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_signed_sandbox_webhook_reconciles_with_provider_and_is_idempotent(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://pg-sandbox.paymaya.com/payments/v1/payments/'.$this->checkoutId => Http::response([
            'id' => $this->checkoutId,
            'status' => 'PAYMENT_SUCCESS',
            'requestReferenceNumber' => $this->reference,
            'amount' => '12.50',
            'currency' => 'PHP',
            'isPaid' => true,
        ], 200)]);

        $this->webhook()->assertOk()->assertJsonPath('status', 'paid');
        $this->webhook()->assertOk()->assertJsonPath('duplicate', true);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('maya_sandbox_attempts', ['checkout_id' => $this->checkoutId, 'status' => 'paid'], 'maya_attempts');
        $this->assertSame(1, DB::connection('maya_attempts')->table('maya_sandbox_webhook_events')->count());
    }

    public function test_webhook_rejects_wrong_source_timestamp_signature_and_amount(): void
    {
        Http::preventStrayRequests();
        $this->webhook(ip: '127.0.0.1')->assertUnauthorized();
        $this->webhook(timestamp: (string) ((int) floor(microtime(true) * 1000) - 600_000))->assertUnauthorized();
        $this->webhook(invalidSignature: true)->assertUnauthorized();
        $this->webhook(amount: '12.51')->assertStatus(422);
        Http::assertNothingSent();
        $this->assertSame(0, DB::connection('maya_attempts')->table('maya_sandbox_webhook_events')->count());
    }

    private function webhook(string $ip = '13.229.160.234', ?string $timestamp = null, bool $invalidSignature = false, string $amount = '12.50')
    {
        $payload = [
            'id' => $this->checkoutId,
            'requestReferenceNumber' => $this->reference,
            'amount' => $amount,
            'currency' => 'PHP',
            'status' => 'PAYMENT_SUCCESS',
        ];
        $nonce = str_repeat('a', 32);
        $signed = 'amount='.$amount.'&currency=PHP&id='.$this->checkoutId.'&requestReferenceNumber='.$this->reference.'&status=PAYMENT_SUCCESS&nonce='.$nonce;
        openssl_sign($signed, $signature, $this->privateKey, OPENSSL_ALGO_SHA256);
        if ($invalidSignature) {
            $signature[0] = chr(ord($signature[0]) ^ 1);
        }
        $server = [
            'REMOTE_ADDR' => $ip,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_MAYA_WEBHOOK_TIMESTAMP' => $timestamp ?? (string) floor(microtime(true) * 1000),
            'HTTP_X_MAYA_WEBHOOK_SIGNATURE' => 'nonce='.$nonce.',v1='.bin2hex($signature),
        ];

        return $this->call('POST', '/api/webhooks/maya/sandbox', [], [], [], $server, json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
