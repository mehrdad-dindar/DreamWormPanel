<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramBotService
{
    public function sendMessage(
        int|string $chatId,
        string $text,
        ?int $replyToMessageId = null,
        string $parseMode = 'HTML',
        ?array $replyMarkup = null
    ): array {
        $token = (string) config('services.telegram-bot-api.token');
        $baseUrl = rtrim((string) config('services.telegram-bot-api.base_url', 'https://api.telegram.org'), '/');
        $proxySecret = (string) config('services.telegram-bot-api.proxy_secret', '');

        if ($token === '' || empty($chatId)) {
            Log::warning('TelegramBotService: missing bot token or chat_id.');

            return ['ok' => false, 'description' => 'Missing token or chat_id'];
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => $parseMode,
            'disable_web_page_preview' => true,
        ];

        if ($replyToMessageId !== null) {
            $payload['reply_parameters'] = [
                'message_id' => $replyToMessageId,
                'allow_sending_without_reply' => true,
            ];
        }

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }

        try {
            $client = Http::timeout(15)->retry(2, 500);

            if ($proxySecret !== '') {
                $client = $client->withHeaders(['X-Proxy-Secret' => $proxySecret]);
            }

            $response = $client->post("{$baseUrl}/bot{$token}/sendMessage", $payload);

            if (! $response->successful()) {
                Log::error('Telegram sendMessage failed', [
                    'chat_id' => $chatId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }

            return $response->json() ?? ['ok' => false];
        } catch (Throwable $e) {
            Log::error('Telegram sendMessage exception', [
                'chat_id' => $chatId,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function sendTeamMessage(string $text, ?array $replyMarkup = null): array
    {
        $chatId = (string) config('services.telegram-bot-api.team_chat_id');

        return $this->sendMessage($chatId, $text, null, 'HTML', $replyMarkup);
    }

    public function sendPartnersMessage(string $text, ?array $replyMarkup = null): array
    {
        $chatId = (string) (config('services.telegram-bot-api.partners_chat_id')
            ?: config('services.telegram-bot-api.team_chat_id'));

        return $this->sendMessage($chatId, $text, null, 'HTML', $replyMarkup);
    }

    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
