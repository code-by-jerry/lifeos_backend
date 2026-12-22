<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class Idempotency
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || $key === '') {
            return $next($request);
        }

        $userId = $request->user()?->id;

        if ($userId === null) {
            return $next($request);
        }

        $key = substr(trim($key), 0, 128);
        $requestHash = hash('sha256', $request->path().'|'.$request->getContent());

        $existing = DB::table('idempotency_keys')
            ->where('user_id', $userId)
            ->where('key', $key)
            ->first();

        if ($existing !== null) {
            if ($existing->request_hash !== $requestHash) {
                return response()->json([
                    'error' => [
                        'code' => 'conflict',
                        'message' => 'This Idempotency-Key has already been used with a different request payload.',
                    ],
                ], 409);
            }

            return response((string) $existing->response_body, (int) $existing->response_status, [
                'Content-Type' => 'application/json',
                'Idempotency-Replayed' => 'true',
            ]);
        }

        $response = $next($request);

        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            DB::table('idempotency_keys')->insertOrIgnore([
                'user_id' => $userId,
                'key' => $key,
                'request_hash' => $requestHash,
                'response_status' => $response->getStatusCode(),
                'response_body' => (string) $response->getContent(),
                'created_at' => now(),
            ]);
        }

        return $response;
    }
}
