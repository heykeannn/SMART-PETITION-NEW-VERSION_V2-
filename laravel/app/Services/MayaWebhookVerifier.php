<?php

namespace App\Services;

use Illuminate\Http\Request;
use JsonException;
use RuntimeException;

class MayaWebhookVerifier
{
    /** @return array<string, mixed> */
    public function verify(Request $request): array
    {
        if (! in_array($request->ip(), config('services.maya.webhook_sandbox_ips', []), true)) {
            throw new RuntimeException('Untrusted Maya webhook source.');
        }

        $timestamp = (string) $request->header('X-Maya-Webhook-Timestamp', '');
        if (preg_match('/^[0-9]{13}$/D', $timestamp) !== 1
            || abs((int) floor(microtime(true) * 1000) - (int) $timestamp) > 300_000) {
            throw new RuntimeException('Invalid Maya webhook timestamp.');
        }

        $header = (string) $request->header('X-Maya-Webhook-Signature', '');
        $parts = [];
        foreach (explode(',', $header) as $item) {
            $pair = explode('=', trim($item), 2);
            if (count($pair) === 2 && ! isset($parts[$pair[0]])) {
                $parts[$pair[0]] = $pair[1];
            }
        }
        $nonce = $parts['nonce'] ?? '';
        $signature = $parts['v1'] ?? '';
        if (preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1
            || preg_match('/^[a-f0-9]{512}$/D', $signature) !== 1) {
            throw new RuntimeException('Invalid Maya webhook signature header.');
        }

        $raw = $request->getContent();
        if (strlen($raw) > 65_536) {
            throw new RuntimeException('Maya webhook payload is too large.');
        }
        try {
            $payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('Invalid Maya webhook JSON.');
        }
        if (! is_array($payload) || array_is_list($payload)) {
            throw new RuntimeException('Invalid Maya webhook payload.');
        }

        $pairs = [];
        $this->flatten($payload, '', $pairs);
        sort($pairs, SORT_STRING);
        $signed = implode('&', $pairs).'&nonce='.$nonce;
        $binarySignature = hex2bin($signature);
        $valid = false;
        foreach (config('services.maya.webhook_sandbox_public_keys', []) as $publicKey) {
            if (openssl_verify($signed, $binarySignature, $publicKey, OPENSSL_ALGO_SHA256) === 1) {
                $valid = true;
                break;
            }
        }
        if (! $valid) {
            throw new RuntimeException('Maya webhook signature verification failed.');
        }

        return $payload;
    }

    /** @param array<string|int, mixed> $value
     * @param  array<int, string>  $pairs
     */
    private function flatten(array $value, string $prefix, array &$pairs): void
    {
        foreach ($value as $key => $item) {
            if ($item === null || $item === '' || $item === []) {
                continue;
            }
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($item)) {
                $this->flatten($item, $path, $pairs);

                continue;
            }
            if (! is_string($item) && ! is_int($item) && ! is_float($item) && ! is_bool($item)) {
                throw new RuntimeException('Unsupported Maya webhook value.');
            }
            $text = is_bool($item) ? ($item ? 'true' : 'false') : (string) $item;
            $pairs[] = $path.'='.$text;
        }
    }
}
