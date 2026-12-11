<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class VerifyNativeMayaRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.maya.service_secret');
        $timestamp = (string) $request->header('X-EVSU-Timestamp', '');
        $nonce = (string) $request->header('X-EVSU-Nonce', '');
        $signature = (string) $request->header('X-EVSU-Signature', '');
        $message = strtoupper($request->method())."\n".$request->getRequestUri()."\n".$timestamp."\n".$nonce."\n".$request->getContent();

        abort_unless(strlen($secret) >= 32 && ctype_digit($timestamp)
            && abs(now()->timestamp - (int) $timestamp) <= 60
            && preg_match('/^[a-f0-9]{32}$/D', $nonce) === 1
            && preg_match('/^[a-f0-9]{64}$/D', $signature) === 1
            && hash_equals(hash_hmac('sha256', $message, $secret), $signature), 401);

        $accepted = Cache::store('file')->add('maya-native-request:'.$nonce, true, now()->addMinutes(2));
        abort_unless($accepted, 409);

        $response = $next($request);
        $responseBody = (string) $response->getContent();
        $responseMessage = $timestamp."\n".$nonce."\n".$responseBody;
        $response->headers->set('X-EVSU-Timestamp', $timestamp);
        $response->headers->set('X-EVSU-Nonce', $nonce);
        $response->headers->set('X-EVSU-Response-Signature', hash_hmac('sha256', $responseMessage, $secret));

        return $response;
    }
}
