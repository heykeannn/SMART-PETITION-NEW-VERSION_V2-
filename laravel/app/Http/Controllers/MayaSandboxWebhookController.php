<?php

namespace App\Http\Controllers;

use App\Services\MayaSandboxGateway;
use App\Services\MayaWebhookVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MayaSandboxWebhookController extends Controller
{
    public function receive(Request $request, MayaWebhookVerifier $verifier, MayaSandboxGateway $gateway): JsonResponse
    {
        try {
            $gateway->assertSandboxConfiguration();
            $payload = $verifier->verify($request);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Maya webhook authentication failed.'], 401);
        }

        $checkoutId = (string) ($payload['id'] ?? '');
        $reference = (string) ($payload['requestReferenceNumber'] ?? '');
        $status = strtoupper((string) ($payload['paymentStatus'] ?? $payload['status'] ?? ''));
        $amount = (string) ($payload['totalAmount']['value'] ?? $payload['amount'] ?? '');
        $currency = strtoupper((string) ($payload['totalAmount']['currency'] ?? $payload['currency'] ?? ''));
        $amountCents = preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/D', $amount, $parts) === 1
            ? ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0')
            : 0;
        if (preg_match('/^[a-f0-9-]{36}$/iD', $checkoutId) !== 1
            || preg_match('/^EVSUM-[A-Z0-9]{24}$/D', $reference) !== 1
            || ! in_array($status, ['PAYMENT_SUCCESS', 'PAYMENT_FAILED', 'PAYMENT_EXPIRED', 'PAYMENT_CANCELLED'], true)
            || $currency !== 'PHP' || $amountCents < 1) {
            return response()->json(['message' => 'Invalid Maya webhook payment details.'], 422);
        }

        $store = DB::connection('maya_attempts');
        $attempt = $store->table('maya_sandbox_attempts')->where('checkout_id', $checkoutId)
            ->where('request_reference_number', $reference)->first();
        if (! $attempt || (int) $attempt->amount_cents !== $amountCents || $attempt->currency !== $currency
            || (int) $attempt->student_id < 1 || (int) $attempt->assessment_id < 1) {
            return response()->json(['message' => 'Maya webhook did not match an authorized assessment.'], 422);
        }

        $eventKey = hash('sha256', $checkoutId.'|'.$reference.'|'.$status);
        if ($store->table('maya_sandbox_webhook_events')->where('event_key', $eventKey)->exists()) {
            return response()->json(['accepted' => true, 'duplicate' => true]);
        }

        try {
            $reconciled = $gateway->reconcile($reference, (int) $attempt->student_id);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Maya provider verification is temporarily unavailable.'], 503);
        }
        $store->table('maya_sandbox_webhook_events')->insertOrIgnore([
            'event_key' => $eventKey,
            'attempt_id' => $attempt->id,
            'provider_status' => $status,
            'reconciled_status' => $reconciled['status'],
            'created_at' => now(),
        ]);

        return response()->json(['accepted' => true, 'duplicate' => false, 'status' => $reconciled['status']]);
    }
}
