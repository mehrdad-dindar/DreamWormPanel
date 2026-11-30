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

        $routeTag = $this->detectRouteTag($text, $message);

        if ($routeTag === null) {
            return response()->json(['ok' => true, 'ignored' => 'not_addressed_to_bot']);
        }

        try {
            $updateRecord = TelegramUpdate::create([
                'platform' => MessengerService::PLATFORM_TELEGRAM,
                'update_id' => (int) $updateId,
                'message_id' => isset($message['message_id']) ? (int) $message['message_id'] : null,
                'chat_id' => isset($message['chat']['id']) ? (int) $message['chat']['id'] : null,
                'telegram_user_id' => isset($message['from']['id']) ? (int) $message['from']['id'] : null,
                'hashtag' => $routeTag,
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

    private function detectRouteTag(string $text, array $message): ?string
    {
        if (preg_match('/^\/start(?:\s|@|$)/i', $text) === 1) {
            return '#start';
        }

        foreach (self::SUPPORTED_HASHTAGS as $hashtag) {
            if (preg_match('/(?:^|\s)' . preg_quote($hashtag, '/') . '(?=\s|$|[:،.])/u', $text) === 1) {
                return $hashtag;
            }
        }

        $botUsername = ltrim((string) config('services.telegram-bot-api.username', ''), '@');
        $replyFrom = $message['reply_to_message']['from'] ?? null;
        $isReplyToBot = is_array($replyFrom) && (
                ! empty($replyFrom['is_bot'])
                || ($botUsername !== '' && strcasecmp((string) ($replyFrom['username'] ?? ''), $botUsername) === 0)
            );

        $mentionsAlex = preg_match('/(?:^|[\s،.؟!@])(الکس|آلکس|alex)(?=$|[\s،.؟!:.,])/iu', $text) === 1
            || ($botUsername !== '' && stripos($text, '@' . $botUsername) !== false);

        if ($isReplyToBot || $mentionsAlex) {
            return '#الکس';
        }

        return null;
    }
}
