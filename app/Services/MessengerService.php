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
        ?int $replyToMessageId = null
    ): array {
        if ($platform === self::PLATFORM_BALE) {
            return $this->bale->sendMessage($chatId, $htmlText, $replyToMessageId);
        }

        return $this->telegram->sendMessage($chatId, $htmlText, $replyToMessageId);
    }

    /**
     * Send a direct private message (PV) to a user across Telegram and Bale.
     * Returns true if at least one platform delivered successfully.
     */
    public function sendDirectToUser(User $user, string $htmlText): bool
    {
        $delivered = false;

        if ($user->telegram_id && filled(config('services.telegram-bot-api.token'))) {
            $res = $this->telegram->sendMessage($user->telegram_id, $htmlText);
            if (! empty($res['ok'])) {
                $delivered = true;
            }
        }

        if ($user->bale_id && $this->bale->isEnabled()) {
            $res = $this->bale->sendMessage($user->bale_id, $htmlText);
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
        bool $mirrorToOtherPlatform = true
    ): void {
        $this->sendToPlatform($originPlatform, $originChatId, $htmlText, $originMessageId);

        if (! $mirrorToOtherPlatform || ! config('services.bale.mirror_cross_platform', true)) {
            return;
        }

        if ($originPlatform === self::PLATFORM_TELEGRAM && $this->bale->isEnabled()) {
            $baleTeamChatId = (string) config('services.bale.team_chat_id');
            if ($baleTeamChatId !== '' && (string) $originChatId !== $baleTeamChatId) {
                $mirrored = "📡 <i>[همگام‌سازی از تلگرام]</i>\n{$htmlText}";
                $this->bale->sendMessage($baleTeamChatId, $mirrored);
            }
        } elseif ($originPlatform === self::PLATFORM_BALE) {
            $telegramTeamChatId = (string) config('services.telegram-bot-api.team_chat_id');
            if ($telegramTeamChatId !== '' && (string) $originChatId !== $telegramTeamChatId && filled(config('services.telegram-bot-api.token'))) {
                $mirrored = "📡 <i>[همگام‌سازی از بله]</i>\n{$htmlText}";
                $this->telegram->sendMessage($telegramTeamChatId, $mirrored);
            }
        }
    }

    public function broadcastToTeam(string $htmlText): void
    {
        if (filled(config('services.telegram-bot-api.token')) && filled(config('services.telegram-bot-api.team_chat_id'))) {
            $this->telegram->sendTeamMessage($htmlText);
        }

        if ($this->bale->isEnabled() && filled(config('services.bale.team_chat_id'))) {
            $this->bale->sendTeamMessage($htmlText);
        }
    }

    public function broadcastToPartners(string $htmlText): void
    {
        if (filled(config('services.telegram-bot-api.token'))) {
            $this->telegram->sendPartnersMessage($htmlText);
        }

        if ($this->bale->isEnabled()) {
            $this->bale->sendPartnersMessage($htmlText);
        }
    }
}
