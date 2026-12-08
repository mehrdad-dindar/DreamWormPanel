<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\TelegramUpdate;
use App\Services\MessengerService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

        if (! $updateId) {
            return response()->json(['ok' => true, 'ignored' => 'missing_update_id']);
        }

        // Handle Inline Keyboard CallbackQuery
        if (isset($payload['callback_query']) && is_array($payload['callback_query'])) {
            $cb = $payload['callback_query'];
            if (! empty($cb['from']['is_bot'])) {
                return response()->json(['ok' => true, 'ignored' => 'bot_callback']);
            }

            return $this->enqueueUpdate(
                platform: MessengerService::PLATFORM_TELEGRAM,
                updateId: (int) $updateId,
                messageId: isset($cb['message']['message_id']) ? (int) $cb['message']['message_id'] : null,
                chatId: isset($cb['message']['chat']['id']) ? (int) $cb['message']['chat']['id'] : null,
                userId: isset($cb['from']['id']) ? (int) $cb['from']['id'] : null,
                routeTag: '#callback',
                payload: $payload
            );
        }

        $message = $payload['message'] ?? null;
        if (! is_array($message) || ! empty($message['from']['is_bot'])) {
            return response()->json(['ok' => true, 'ignored' => 'unsupported_or_bot_message']);
        }

        $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));
        if ($text === '') {
            return response()->json(['ok' => true, 'ignored' => 'empty_text']);
        }

        $routeTag = $this->detectRouteTag($text, $message);
        if ($routeTag === null) {
            return response()->json(['ok' => true, 'ignored' => 'not_addressed_to_bot']);
        }

        return $this->enqueueUpdate(
            platform: MessengerService::PLATFORM_TELEGRAM,
            updateId: (int) $updateId,
            messageId: isset($message['message_id']) ? (int) $message['message_id'] : null,
            chatId: isset($message['chat']['id']) ? (int) $message['chat']['id'] : null,
            userId: isset($message['from']['id']) ? (int) $message['from']['id'] : null,
            routeTag: $routeTag,
            payload: $payload
        );
    }

    private function enqueueUpdate(
        string $platform,
        int $updateId,
        ?int $messageId,
        ?int $chatId,
        ?int $userId,
        string $routeTag,
        array $payload
    ): JsonResponse {
        try {
            $updateRecord = TelegramUpdate::create([
                'platform' => $platform,
                'update_id' => $updateId,
                'message_id' => $messageId,
                'chat_id' => $chatId,
                'telegram_user_id' => $userId,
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

        $chatId = (int) ($message['chat']['id'] ?? 0);
        $userId = (int) ($message['from']['id'] ?? 0);
        $replyToId = (int) ($message['reply_to_message']['message_id'] ?? 0);

        if ($replyToId > 0 && Cache::has("tx_note_prompt:" . MessengerService::PLATFORM_TELEGRAM . ":{$chatId}:{$replyToId}")) {
            return '#tx_note';
        }

        if ($userId > 0 && Cache::has("tx_note_user:" . MessengerService::PLATFORM_TELEGRAM . ":{$chatId}:{$userId}")) {
            return '#tx_note';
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
