<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MayaSandboxGateway
{
    private const BASE_URL = 'https://pg-sandbox.paymaya.com';

    public function createCheckout(array $input): array
    {
        $this->assertSandboxConfiguration();
        $this->validateCheckoutInput($input);

        $store = DB::connection('maya_attempts');
        $activeKey = $input['student_id'].':'.$input['assessment_id'];
        $reference = 'EVSUM-'.Str::upper(Str::random(24));
        $reservation = $store->transaction(function () use ($store, $activeKey, $input, $reference): array {
            $existing = $store->table('maya_sandbox_attempts')->where('active_key', $activeKey)->first();
            if ($existing) {
                if ($existing->checkout_url && in_array($existing->status, ['pending', 'processing'], true)) {
                    return ['existing' => $this->serializeAttempt($existing)];
                }
                if ($existing->status === 'paid') {
                    return ['existing' => $this->serializeAttempt($existing)];
                }
                throw new RuntimeException('A Maya sandbox attempt is being reconciled. Do not retry checkout creation.');
            }

            $attemptId = $store->table('maya_sandbox_attempts')->insertGetId([
                'request_reference_number' => $reference,
                'student_id' => $input['student_id'],
                'assessment_id' => $input['assessment_id'],
                'group_id' => $input['group_id'],
                'petition_id' => $input['petition_id'],
                'assessment_revision' => $input['assessment_revision'],
                'amount_cents' => $input['amount_cents'],
                'currency' => 'PHP',
                'status' => 'creating',
                'active_key' => $activeKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['id' => $attemptId];
        });
        if (isset($reservation['existing'])) {
            return $reservation['existing'];
        }
        $attemptId = (int) $reservation['id'];

        $returnUrl = $this->returnUrl($reference);
        $amount = number_format($input['amount_cents'] / 100, 2, '.', '');
        $payload = [
            'totalAmount' => ['value' => $amount, 'currency' => 'PHP'],
            'items' => [[
                'name' => 'Petition assessment',
                'quantity' => 1,
                'totalAmount' => ['value' => $amount, 'currency' => 'PHP'],
            ]],
            'redirectUrl' => ['success' => $returnUrl, 'failure' => $returnUrl, 'cancel' => $returnUrl],
            'requestReferenceNumber' => $reference,
        ];

        try {
            $response = Http::connectTimeout(5)->timeout(20)->acceptJson()
                ->withBasicAuth((string) config('services.maya.public_key'), '')
                ->post(self::BASE_URL.'/checkout/v1/checkouts', $payload);
        } catch (ConnectionException $exception) {
            $store->table('maya_sandbox_attempts')->where('id', $attemptId)->update([
                'status' => 'reconciliation_required', 'error_code' => 'provider_timeout', 'updated_at' => now(),
            ]);
            throw new RuntimeException('Maya did not confirm checkout creation. The attempt is locked for reconciliation.', previous: $exception);
        }

        if (! $response->successful()) {
            $store->table('maya_sandbox_attempts')->where('id', $attemptId)->update([
                'status' => 'failed', 'active_key' => null, 'error_code' => 'provider_rejected', 'updated_at' => now(),
            ]);
            throw new RuntimeException('Maya rejected the sandbox checkout request.');
        }

        $checkoutId = (string) $response->json('checkoutId', '');
        $checkoutUrl = (string) $response->json('redirectUrl', '');
        if ($checkoutId === '' || ! $this->isTrustedCheckoutUrl($checkoutUrl)) {
            $store->table('maya_sandbox_attempts')->where('id', $attemptId)->update([
                'status' => 'reconciliation_required',
                'error_code' => 'invalid_provider_response',
                'updated_at' => now(),
            ]);
            throw new RuntimeException('Maya returned an incomplete or untrusted checkout response.');
        }

        $store->table('maya_sandbox_attempts')->where('id', $attemptId)->update([
            'checkout_id' => $checkoutId,
            'checkout_url' => $checkoutUrl,
            'status' => 'pending',
            'updated_at' => now(),
        ]);

        return $this->serializeAttempt($store->table('maya_sandbox_attempts')->where('id', $attemptId)->first());
    }

    public function findAttempt(int $studentId, int $assessmentId): ?array
    {
        $this->assertSandboxConfiguration();
        $attempt = DB::connection('maya_attempts')->table('maya_sandbox_attempts')
            ->where('student_id', $studentId)
            ->where('assessment_id', $assessmentId)
            ->latest('id')
            ->first();

        return $attempt ? $this->serializeAttempt($attempt) : null;
    }

    public function findAttemptByReference(string $reference, int $studentId): ?array
    {
        $this->assertSandboxConfiguration();
        $attempt = DB::connection('maya_attempts')->table('maya_sandbox_attempts')
            ->where('request_reference_number', $reference)
            ->where('student_id', $studentId)
            ->first();

        return $attempt ? $this->serializeAttempt($attempt) : null;
    }

    public function reconcile(string $reference, int $studentId): array
    {
        $this->assertSandboxConfiguration();
        $store = DB::connection('maya_attempts');
        $attempt = $store->table('maya_sandbox_attempts')
            ->where('request_reference_number', $reference)
            ->where('student_id', $studentId)
            ->first();

        if (! $attempt) {
            throw new RuntimeException('Maya sandbox attempt not found.');
        }
        if (! $attempt->checkout_id) {
            throw new RuntimeException('Maya checkout ID is unavailable; the attempt requires manual reconciliation.');
        }

        $response = Http::connectTimeout(5)->timeout(15)->acceptJson()
            ->withBasicAuth((string) config('services.maya.secret_key'), '')
            ->get(self::BASE_URL.'/payments/v1/payments/'.rawurlencode($attempt->checkout_id));

        if (! $response->successful() || (string) $response->json('id', '') !== $attempt->checkout_id) {
            throw new RuntimeException('Maya payment status is temporarily unavailable.');
        }

        // The payment-details endpoint returns `status`, `amount`, and `currency`;
        // accept the checkout-style aliases as well for provider payload variants.
        $status = strtoupper((string) ($response->json('paymentStatus') ?? $response->json('status', '')));
        $providerReference = (string) $response->json('requestReferenceNumber', '');
        $amount = (string) ($response->json('totalAmount.value') ?? $response->json('amount', ''));
        $currency = strtoupper((string) ($response->json('totalAmount.currency') ?? $response->json('currency', '')));
        $transactionId = (string) $response->json('id', '');
        $receivedCents = preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/D', $amount, $amountParts) === 1
            ? ((int) $amountParts[1] * 100) + (int) str_pad($amountParts[2] ?? '', 2, '0')
            : 0;

        $matched = $providerReference === $attempt->request_reference_number
            && $receivedCents === (int) $attempt->amount_cents
            && $currency === 'PHP'
            && $transactionId === $attempt->checkout_id;
        $mapped = match ($status) {
            'PAYMENT_SUCCESS', 'CAPTURED' => $matched ? 'paid' : 'reconciliation_required',
            'PAYMENT_FAILED', 'AUTH_FAILED' => $matched ? 'failed' : 'reconciliation_required',
            'PAYMENT_EXPIRED', 'CAPTURE_HOLD_EXPIRED' => $matched ? 'expired' : 'reconciliation_required',
            'PAYMENT_CANCELLED', 'VOIDED' => $matched ? 'cancelled' : 'reconciliation_required',
            'REFUNDED' => $matched ? 'refunded' : 'reconciliation_required',
            default => 'processing',
        };

        $store->table('maya_sandbox_attempts')->where('id', $attempt->id)->update([
            'provider_status' => $status !== '' ? $status : null,
            'provider_transaction_id' => in_array($mapped, ['paid', 'refunded'], true) ? $transactionId : null,
            'status' => $mapped,
            'payment_method' => (string) ($response->json('paymentMethod.type') ?? ''),
            'verified_at' => in_array($mapped, ['paid', 'reconciliation_required'], true) ? now() : null,
            'paid_at' => $mapped === 'paid' ? now() : null,
            'error_code' => $matched ? null : 'provider_details_mismatch',
            'active_key' => in_array($mapped, ['failed', 'expired', 'cancelled'], true) ? null : $attempt->active_key,
            'updated_at' => now(),
        ]);

        return $this->serializeAttempt($store->table('maya_sandbox_attempts')->where('id', $attempt->id)->first());
    }

    private function validateCheckoutInput(array $input): void
    {
        foreach (['student_id', 'assessment_id', 'group_id', 'petition_id', 'assessment_revision', 'amount_cents'] as $key) {
            if (! isset($input[$key]) || ! is_int($input[$key]) || $input[$key] < 1) {
                throw new RuntimeException('Invalid server-authorized checkout details.');
            }
        }
        if (($input['currency'] ?? '') !== 'PHP' || $input['amount_cents'] > 100_000_000) {
            throw new RuntimeException('Only valid PHP sandbox assessments are accepted.');
        }
    }

    public function assertSandboxConfiguration(): void
    {
        $attemptDatabase = (string) config('database.connections.maya_attempts.database');
        $absolutePath = str_starts_with($attemptDatabase, '/') ? $attemptDatabase : base_path($attemptDatabase);
        $publicPath = public_path().DIRECTORY_SEPARATOR;
        $appPath = base_path().DIRECTORY_SEPARATOR;
        $inMemoryTestStore = app()->environment('testing') && $attemptDatabase === ':memory:';
        $outsideApplication = $inMemoryTestStore || ! str_starts_with($absolutePath, $appPath);
        $outsidePublic = $inMemoryTestStore || ! str_starts_with($absolutePath, $publicPath);
        $enabled = filter_var(config('services.maya.enabled'), FILTER_VALIDATE_BOOLEAN);
        $liveEnabled = filter_var(config('services.maya.live_enabled'), FILTER_VALIDATE_BOOLEAN);

        if (! app()->environment(['local', 'testing']) || ! $enabled || $liveEnabled
            || config('services.maya.mode') !== 'sandbox'
            || ! str_starts_with((string) config('services.maya.public_key'), 'pk-')
            || ! str_starts_with((string) config('services.maya.secret_key'), 'sk-')
            || strlen((string) config('services.maya.service_secret')) < 32
            || ! $outsideApplication || ! $outsidePublic) {
            throw new RuntimeException('Maya sandbox service is disabled or incorrectly isolated.');
        }

        $returnUrl = (string) config('services.maya.return_url');
        $parts = parse_url($returnUrl);
        if (! is_array($parts) || ! in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost'], true)
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            throw new RuntimeException('Maya sandbox return URL must remain on loopback.');
        }
    }

    private function returnUrl(string $reference): string
    {
        $url = (string) config('services.maya.return_url');
        $parts = parse_url($url);
        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        $query['reference'] = $reference;
        $base = ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? '127.0.0.1');
        if (isset($parts['port'])) {
            $base .= ':'.$parts['port'];
        }

        return $base.($parts['path'] ?? '/student/maya_return.php').'?'.http_build_query($query);
    }

    private function isTrustedCheckoutUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user']) && ! isset($parts['pass'])
            && in_array($parts['host'] ?? '', [
                'payments-web-sandbox.paymaya.com',
                'payments-web-sandbox.maya.ph',
            ], true);
    }

    private function serializeAttempt(object $attempt): array
    {
        return [
            'reference' => $attempt->request_reference_number,
            'student_id' => (int) $attempt->student_id,
            'assessment_id' => (int) $attempt->assessment_id,
            'group_id' => (int) $attempt->group_id,
            'petition_id' => (int) $attempt->petition_id,
            'assessment_revision' => (int) $attempt->assessment_revision,
            'amount_cents' => (int) $attempt->amount_cents,
            'currency' => $attempt->currency,
            'status' => $attempt->status,
            'checkout_id' => $attempt->checkout_id,
            'checkout_url' => $attempt->checkout_url,
            'provider_status' => $attempt->provider_status,
            'provider_transaction_id' => $attempt->provider_transaction_id,
            'payment_method' => $attempt->payment_method,
            'verified_at' => $attempt->verified_at,
            'paid_at' => $attempt->paid_at,
        ];
    }
}
