<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\TelegramUpdate;
use App\Services\MessengerService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    private const SUPPORTED_HASHTAGS = [
        '#گزارش',
        '#مالی',
        '#وظیفه',
        '#انجام',
        '#بچ',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->all();
        $updateId = $payload['update_id'] ?? null;
        $message = $payload['message'] ?? null;

        if (! $updateId || ! is_array($message)) {
            return response()->json(['ok' => true, 'ignored' => 'unsupported_update']);
        }

        if (! empty($message['from']['is_bot'])) {
            return response()->json(['ok' => true, 'ignored' => 'bot_message']);
        }

        $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));

        if ($text === '') {
            return response()->json(['ok' => true, 'ignored' => 'empty_text']);
        }

        $hashtag = $this->extractFirstSupportedHashtag($text);

        if ($hashtag === null) {
            return response()->json(['ok' => true, 'ignored' => 'no_supported_hashtag']);
        }

        try {
            $updateRecord = TelegramUpdate::create([
                'platform' => MessengerService::PLATFORM_TELEGRAM,
                'update_id' => (int) $updateId,
                'message_id' => isset($message['message_id']) ? (int) $message['message_id'] : null,
                'chat_id' => isset($message['chat']['id']) ? (int) $message['chat']['id'] : null,
                'telegram_user_id' => isset($message['from']['id']) ? (int) $message['from']['id'] : null,
                'hashtag' => $hashtag,
                'status' => TelegramUpdate::STATUS_QUEUED,
            ]);
        } catch (QueryException) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        match (config('services.messenger.dispatch_mode', 'queue')) {
            'after_response' => ProcessTelegramUpdateJob::dispatchAfterResponse($updateRecord->id, $payload),
            'sync' => ProcessTelegramUpdateJob::dispatchSync($updateRecord->id, $payload),
            default => ProcessTelegramUpdateJob::dispatch($updateRecord->id, $payload),
        };

        return response()->json(['ok' => true, 'queued' => true]);
    }

    private function extractFirstSupportedHashtag(string $text): ?string
    {
        foreach (self::SUPPORTED_HASHTAGS as $hashtag) {
            if (preg_match('/(?:^|\s)' . preg_quote($hashtag, '/') . '(?=\s|$|[:،.])/u', $text) === 1) {
                return $hashtag;
            }
        }

        return null;
    }
}
