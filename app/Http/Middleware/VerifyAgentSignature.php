<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies requests from the Python import agent
 * (scripts/agent-runtime/sources/wasser_market_api.py):
 *
 *   Authorization: Bearer <key>
 *   X-Wasser-Signature: sha256=HMAC_SHA256(secret, "{timestamp}\n{nonce}\n{idempotency_key}\n{sha256(body)}")
 */
class VerifyAgentSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = config('wasser.import_api.key');
        $secret = config('wasser.import_api.secret');
        if (! $key || ! $secret) {
            return $this->deny('Import API is not configured', 503);
        }

        if (! hash_equals($key, (string) $request->bearerToken())) {
            return $this->deny('Invalid API key', 401);
        }

        $timestamp = (string) $request->header('X-Wasser-Timestamp');
        $nonce = (string) $request->header('X-Wasser-Nonce');
        $idempotencyKey = (string) $request->header('Idempotency-Key');
        $signature = (string) $request->header('X-Wasser-Signature');

        if ($timestamp === '' || $nonce === '' || $idempotencyKey === '' || ! str_starts_with($signature, 'sha256=')) {
            return $this->deny('Missing signature headers', 400);
        }
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > config('wasser.import_api.max_clock_skew')) {
            return $this->deny('Timestamp outside the allowed window', 401);
        }

        $digest = hash('sha256', $request->getContent());
        $expected = hash_hmac('sha256', "{$timestamp}\n{$nonce}\n{$idempotencyKey}\n{$digest}", $secret);
        if (! hash_equals($expected, substr($signature, 7))) {
            return $this->deny('Invalid signature', 401);
        }

        // Replay guard: a nonce is accepted once within the clock-skew window.
        if (! Cache::add('agent-nonce:'.hash('sha256', $nonce), 1, config('wasser.import_api.max_clock_skew') * 2)) {
            return $this->deny('Nonce already used', 409);
        }

        return $next($request);
    }

    private function deny(string $message, int $status): Response
    {
        return response()->json(['ok' => false, 'error' => $message], $status);
    }
}
