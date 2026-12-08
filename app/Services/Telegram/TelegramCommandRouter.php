<?php

namespace App\Services\Telegram;

use App\Models\TelegramUpdate;
use App\Models\User;
use App\Services\MessengerService;
use App\Services\Telegram\Handlers\AlexConversationHandler;
use App\Services\Telegram\Handlers\BatchHashtagHandler;
use App\Services\Telegram\Handlers\CallbackQueryHandler;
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
        private readonly CallbackQueryHandler $callbackHandler,
        private readonly MessengerService $messenger,
    ) {}

    /**
     * Returns 'completed', 'retry', or 'failed'.
     */
    public function dispatch(string $platform, string $hashtag, array $payload, ?TelegramUpdate $updateRecord = null): string
    {
        if ($hashtag === '#callback' && isset($payload['callback_query'])) {
            $this->callbackHandler->handle($platform, $payload['callback_query']);

            return 'completed';
        }

        $message = $payload['message'] ?? [];
        $chatId = (int) ($message['chat']['id'] ?? 0);
        $messageId = (int) ($message['message_id'] ?? 0);
        $externalUserId = (int) ($message['from']['id'] ?? 0);
        $firstName = (string) ($message['from']['first_name'] ?? 'همکار');
        $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));
        $repliedText = $message['reply_to_message']['text']
            ?? $message['reply_to_message']['caption']
            ?? null;
        $replyToMessageId = isset($message['reply_to_message']['message_id'])
            ? (int) $message['reply_to_message']['message_id']
            : null;
        $imageFileId = $this->extractImageFileId($message);

        if ($chatId === 0 || $messageId === 0 || $externalUserId === 0) {
            return 'completed';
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

            return 'failed';
        }

        // Send immediate temporary placeholder before calling AI (first attempt only)
        if ($updateRecord !== null && $updateRecord->bot_reply_message_id === null && $this->shouldSendPlaceholder($user, $hashtag)) {
            $sent = $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                '⏳ پیام شما دریافت و ثبت اولیه شد؛ الکس در حال پردازش هوشمند است...',
                $messageId
            );

            $sentId = MessengerService::extractSentMessageId($sent);
            if ($sentId !== null) {
                $updateRecord->update(['bot_reply_message_id' => $sentId]);
            }
        }

        return match ($hashtag) {
            '#start' => $this->runAndComplete(fn () => $this->alexHandler->handleStart($user, $platform, $chatId, $messageId)),
            '#tx_note' => $this->runAndComplete(fn () => $this->callbackHandler->handleNoteReply($user, $platform, $externalUserId, $chatId, $messageId, $replyToMessageId, $text)),
            '#الکس' => $this->runAndComplete(fn () => $this->alexHandler->handleConversation($user, $platform, $externalUserId, $text, $chatId, $messageId, is_string($repliedText) ? $repliedText : null)),
            '#انجام' => $this->runAndComplete(fn () => $this->taskCompleteHandler->handle($user, $platform, $text, $chatId, $messageId)),
            '#گزارش' => $this->reportHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId, $updateRecord),
            '#مالی' => $this->financeHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId, $imageFileId, $updateRecord),
            '#وظیفه' => $this->taskHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId, $updateRecord),
            '#بچ' => $this->batchHandler->handle($user, $platform, $externalUserId, $text, $chatId, $messageId, $updateRecord),
            default => 'completed',
        };
    }

    private function runAndComplete(callable $callback): string
    {
        $callback();

        return 'completed';
    }

    private function shouldSendPlaceholder(User $user, string $hashtag): bool
    {
        return match ($hashtag) {
            '#گزارش' => $user->isFarmMember(),
            '#مالی' => $user->canRecordFinance(),
            '#وظیفه' => $user->canAssignTasks(),
            '#بچ' => $user->canManageBatches(),
            default => false,
        };
    }

    private function extractImageFileId(array $message): ?string
    {
        if (! empty($message['photo']) && is_array($message['photo'])) {
            $largest = end($message['photo']);
            if (is_array($largest) && ! empty($largest['file_id'])) {
                return (string) $largest['file_id'];
            }
        }

        if (! empty($message['document']) && is_array($message['document'])) {
            $mime = (string) ($message['document']['mime_type'] ?? '');
            if (str_starts_with($mime, 'image/') && ! empty($message['document']['file_id'])) {
                return (string) $message['document']['file_id'];
            }
        }

        return null;
    }
}
