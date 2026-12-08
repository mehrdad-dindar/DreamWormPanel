<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyBankSmsSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.bank_sms.secret');

        if ($expected === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Bank SMS webhook secret is not configured.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $provided = (string) ($request->bearerToken() ?: $request->header('X-Bank-Sms-Secret', ''));

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'ok' => false,
                'message' => 'Unauthorized Bank SMS request.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
