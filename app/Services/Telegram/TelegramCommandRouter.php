<?php

namespace App\Services\Telegram;

use App\Models\User;
use App\Services\MessengerService;
use App\Services\Telegram\Handlers\AlexConversationHandler;
use App\Services\Telegram\Handlers\BatchHashtagHandler;
use App\Services\Telegram\Handlers\FinanceHashtagHandler;
use App\Services\Telegram\Handlers\ReportHashtagHandler;
use App\Services\Telegram\Handlers\TaskCompleteHashtagHandler;
use App\Services\Telegram\Handlers\TaskHashtagHandler;
use App\Services\TelegramBotService;

class TelegramCommandRouter
{
    public function __construct(
        private readonly ReportHashtagHandler $reportHandler,
        private readonly FinanceHashtagHandler $financeHandler,
        private readonly TaskHashtagHandler $taskHandler,
        private readonly TaskCompleteHashtagHandler $taskCompleteHandler,
        private readonly BatchHashtagHandler $batchHandler,
        private readonly AlexConversationHandler $alexHandler,
        private readonly MessengerService $messenger,
    ) {}

    public function dispatch(string $platform, string $hashtag, array $payload): void
    {
        $message = $payload['message'] ?? [];
        $chatId = (int) ($message['chat']['id'] ?? 0);
        $messageId = (int) ($message['message_id'] ?? 0);
        $externalUserId = (int) ($message['from']['id'] ?? 0);
        $firstName = (string) ($message['from']['first_name'] ?? 'همکار');
        $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));
        $repliedText = $message['reply_to_message']['text']
            ?? $message['reply_to_message']['caption']
            ?? null;

        if ($chatId === 0 || $messageId === 0 || $externalUserId === 0) {
            return;
        }

        $user = User::findByMessengerId($platform, $externalUserId);

        if (! $user) {
            $safeName = TelegramBotService::escape($firstName);
            $platformName = $platform === MessengerService::PLATFORM_BALE ? 'بله' : 'تلگرام';

            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "سلام {$safeName} عزیز 🌿\nشناسه {$platformName} شما (<code>{$externalUserId}</code>) هنوز به حساب کاربری فارم متصل نشده است. لطفاً با مدیر اجرایی (مهرداد عزیز) هماهنگ بفرمایید.",
                $messageId
            );

            return;
        }

        match ($hashtag) {
            '#start' => $this->alexHandler->handleStart($user, $platform, $chatId, $messageId),
            '#الکس' => $this->alexHandler->handleConversation($user, $platform, $externalUserId, $text, $chatId, $messageId, is_string($repliedText) ? $repliedText : null),
            '#گزارش' => $this->reportHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId),
            '#مالی' => $this->financeHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId),
            '#وظیفه' => $this->taskHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId),
            '#انجام' => $this->taskCompleteHandler->handle($user, $platform, $text, $chatId, $messageId),
            '#بچ' => $this->batchHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId),
            default => null,
        };
    }
}
