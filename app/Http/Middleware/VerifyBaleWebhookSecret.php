<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyBaleWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('services.bale.enabled', false)) {
            return response()->json(['ok' => false, 'message' => 'Bale integration is disabled.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $expectedSecret = (string) config('services.bale.webhook_secret');

        if ($expectedSecret === '') {
            return response()->json(['ok' => false, 'message' => 'Bale webhook secret is not configured.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $providedSecret = (string) $request->route('secret', '');

        if ($providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized Bale webhook request.'], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
