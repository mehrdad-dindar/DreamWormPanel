<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class BaleBotService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.bale.enabled', false)
            && filled(config('services.bale.token'));
    }

    public function sendMessage(
        int|string $chatId,
        string $htmlOrMarkdownText,
        ?int $replyToMessageId = null,
        ?array $replyMarkup = null
    ): array {
        if (! $this->isEnabled() || empty($chatId)) {
            return ['ok' => false, 'description' => 'Bale bot is disabled or missing chat_id'];
        }

        $token = (string) config('services.bale.token');
        $text = self::htmlToBaleMarkdown($htmlOrMarkdownText);

        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
        ];

        if ($replyToMessageId !== null) {
            $payload['reply_to_message_id'] = $replyToMessageId;
        }

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }

        try {
            $response = Http::timeout(15)
                ->retry(2, 500)
                ->post("https://tapi.bale.ai/bot{$token}/sendMessage", $payload);

            if (! $response->successful()) {
                Log::error('Bale sendMessage failed', [
                    'chat_id' => $chatId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }

            return $response->json() ?? ['ok' => false];
        } catch (Throwable $e) {
            Log::error('Bale sendMessage exception', [
                'chat_id' => $chatId,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function sendTeamMessage(string $htmlText, ?array $replyMarkup = null): array
    {
        $chatId = (string) config('services.bale.team_chat_id');

        return $this->sendMessage($chatId, $htmlText, null, $replyMarkup);
    }

    public function sendPartnersMessage(string $htmlText, ?array $replyMarkup = null): array
    {
        $chatId = (string) (config('services.bale.partners_chat_id')
            ?: config('services.bale.team_chat_id'));

        return $this->sendMessage($chatId, $htmlText, null, $replyMarkup);
    }

    public static function htmlToBaleMarkdown(string $html): string
    {
        $converted = preg_replace('/<(?:b|strong)>(.*?)<\/(?:b|strong)>/su', '*$1*', $html) ?? $html;
        $converted = preg_replace('/<(?:i|em)>(.*?)<\/(?:i|em)>/su', '_$1_', $converted) ?? $converted;
        $converted = preg_replace('/<code>(.*?)<\/code>/su', '`$1`', $converted) ?? $converted;
        $converted = strip_tags($converted);

        return html_entity_decode($converted, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
