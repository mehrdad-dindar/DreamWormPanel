<?php

namespace App\Services;

use App\Models\User;

class MessengerService
{
    public const PLATFORM_TELEGRAM = 'telegram';
    public const PLATFORM_BALE = 'bale';

    public function __construct(
        private readonly TelegramBotService $telegram,
        private readonly BaleBotService $bale,
    ) {}

    public function sendToPlatform(
        string $platform,
        int|string $chatId,
        string $htmlText,
        ?int $replyToMessageId = null,
        ?array $replyMarkup = null
    ): array {
        if ($platform === self::PLATFORM_BALE) {
            return $this->bale->sendMessage($chatId, $htmlText, $replyToMessageId, $replyMarkup);
        }

        return $this->telegram->sendMessage($chatId, $htmlText, $replyToMessageId, 'HTML', $replyMarkup);
    }

    public function editMessage(
        string $platform,
        int|string $chatId,
        int $messageId,
        string $htmlText,
        ?array $replyMarkup = null
    ): array {
        if ($platform === self::PLATFORM_BALE) {
            return $this->bale->editMessageText($chatId, $messageId, $htmlText, $replyMarkup);
        }

        return $this->telegram->editMessageText($chatId, $messageId, $htmlText, 'HTML', $replyMarkup);
    }

    public static function extractSentMessageId(array $response): ?int
    {
        $id = data_get($response, 'result.message_id');

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    public function editOrReplyAndMirror(
        string $originPlatform,
        int|string $originChatId,
        ?int $originMessageId,
        ?int $botReplyMessageId,
        string $htmlText,
        bool $mirrorToOtherPlatform = true,
        ?array $replyMarkup = null
    ): void {
        $edited = false;

        if ($botReplyMessageId !== null && $botReplyMessageId > 0) {
            $res = $this->editMessage($originPlatform, $originChatId, $botReplyMessageId, $htmlText, $replyMarkup);
            $edited = ! empty($res['ok']);
        }

        if (! $edited) {
            $this->sendToPlatform($originPlatform, $originChatId, $htmlText, $originMessageId, $replyMarkup);
        }

        if (! $mirrorToOtherPlatform || ! config('services.bale.mirror_cross_platform', true)) {
            return;
        }

        if ($originPlatform === self::PLATFORM_TELEGRAM && $this->bale->isEnabled()) {
            $baleTeamChatId = (string) config('services.bale.team_chat_id');
            if ($baleTeamChatId !== '' && (string) $originChatId !== $baleTeamChatId) {
                $mirrored = "📡 <i>[همگام‌سازی از تلگرام]</i>\n{$htmlText}";
                $this->bale->sendMessage($baleTeamChatId, $mirrored, null, $replyMarkup);
            }
        } elseif ($originPlatform === self::PLATFORM_BALE) {
            $telegramTeamChatId = (string) config('services.telegram-bot-api.team_chat_id');
            if ($telegramTeamChatId !== '' && (string) $originChatId !== $telegramTeamChatId && filled(config('services.telegram-bot-api.token'))) {
                $mirrored = "📡 <i>[همگام‌سازی از بله]</i>\n{$htmlText}";
                $this->telegram->sendMessage($telegramTeamChatId, $mirrored, null, 'HTML', $replyMarkup);
            }
        }
    }

    public function answerCallbackQuery(
        string $platform,
        string $callbackQueryId,
        ?string $text = null,
        bool $showAlert = false
    ): array {
        if ($platform === self::PLATFORM_BALE) {
            return $this->bale->answerCallbackQuery($callbackQueryId, $text, $showAlert);
        }

        return $this->telegram->answerCallbackQuery($callbackQueryId, $text, $showAlert);
    }

    public function downloadFile(string $platform, string $fileId): ?string
    {
        if ($platform === self::PLATFORM_BALE) {
            return $this->bale->downloadFile($fileId);
        }

        return $this->telegram->downloadFile($fileId);
    }

    public function sendDirectToUser(User $user, string $htmlText, ?array $replyMarkup = null): bool
    {
        $delivered = false;

        if ($user->telegram_id && filled(config('services.telegram-bot-api.token'))) {
            $res = $this->telegram->sendMessage($user->telegram_id, $htmlText, null, 'HTML', $replyMarkup);
            if (! empty($res['ok'])) {
                $delivered = true;
            }
        }

        if ($user->bale_id && $this->bale->isEnabled()) {
            $res = $this->bale->sendMessage($user->bale_id, $htmlText, null, $replyMarkup);
            if (! empty($res['ok'])) {
                $delivered = true;
            }
        }

        return $delivered;
    }

    public function replyAndMirror(
        string $originPlatform,
        int|string $originChatId,
        ?int $originMessageId,
        string $htmlText,
        bool $mirrorToOtherPlatform = true,
        ?array $replyMarkup = null
    ): void {
        $this->editOrReplyAndMirror($originPlatform, $originChatId, $originMessageId, null, $htmlText, $mirrorToOtherPlatform, $replyMarkup);
    }

    public function broadcastToTeam(string $htmlText, ?array $replyMarkup = null): void
    {
        if (filled(config('services.telegram-bot-api.token')) && filled(config('services.telegram-bot-api.team_chat_id'))) {
            $this->telegram->sendTeamMessage($htmlText, $replyMarkup);
        }

        if ($this->bale->isEnabled() && filled(config('services.bale.team_chat_id'))) {
            $this->bale->sendTeamMessage($htmlText, $replyMarkup);
        }
    }

    public function broadcastToPartners(string $htmlText, ?array $replyMarkup = null): void
    {
        if (filled(config('services.telegram-bot-api.token'))) {
            $this->telegram->sendPartnersMessage($htmlText, $replyMarkup);
        }

        if ($this->bale->isEnabled()) {
            $this->bale->sendPartnersMessage($htmlText, $replyMarkup);
        }
    }
}
