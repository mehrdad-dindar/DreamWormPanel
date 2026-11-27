<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedSecret = (string) config('services.telegram-bot-api.secret_token');

        if ($expectedSecret === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Telegram webhook secret is not configured.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json([
                'ok' => false,
                'message' => 'Unauthorized webhook request.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
