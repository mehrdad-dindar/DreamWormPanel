<?php

namespace App\Jobs;

use App\Models\TelegramUpdate;
use App\Services\MessengerService;
use App\Services\Telegram\TelegramCommandRouter;
use App\Support\JalaliHelper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessTelegramUpdateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    private const RETRY_DELAYS_MINUTES = [
        1 => 2,
        2 => 5,
        3 => 10,
        4 => 20,
    ];

    public function __construct(
        public int $telegramUpdateId,
        public array $payload,
    ) {}

    public function handle(TelegramCommandRouter $router, MessengerService $messenger): void
    {
        $updateRecord = TelegramUpdate::find($this->telegramUpdateId);

        if (! $updateRecord || $updateRecord->status === TelegramUpdate::STATUS_PROCESSED) {
            return;
        }

        // Persist raw payload so scheduled auto-retries can replay the exact update safely
        $updateRecord->update([
            'status' => TelegramUpdate::STATUS_PROCESSING,
            'payload' => $updateRecord->payload ?: json_encode($this->payload, JSON_UNESCAPED_UNICODE),
        ]);

        $platform = (string) ($updateRecord->platform ?: MessengerService::PLATFORM_TELEGRAM);

        try {
            $result = $router->dispatch(
                platform: $platform,
                hashtag: (string) $updateRecord->hashtag,
                payload: $this->payload,
                updateRecord: $updateRecord
            );

            if ($result === 'retry') {
                $this->scheduleRetry($updateRecord, $platform, $messenger);

                return;
            }

            $updateRecord->update([
                'status' => $result === 'failed' ? TelegramUpdate::STATUS_FAILED : TelegramUpdate::STATUS_PROCESSED,
                'processed_at' => $result === 'completed' ? JalaliHelper::now() : null,
                'next_retry_at' => null,
            ]);
        } catch (Throwable $e) {
            $updateRecord->update([
                'status' => TelegramUpdate::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'next_retry_at' => null,
            ]);

            Log::error('ProcessTelegramUpdateJob failed', [
                'telegram_update_id' => $this->telegramUpdateId,
                'platform' => $platform,
                'error' => $e->getMessage(),
            ]);

            $this->notifyFatalFailure($updateRecord, $platform, $messenger);
        }
    }

    private function scheduleRetry(TelegramUpdate $updateRecord, string $platform, MessengerService $messenger): void
    {
        $nextAttempt = (int) $updateRecord->retry_count + 1;
        $chatId = (int) ($updateRecord->chat_id ?: data_get($this->payload, 'message.chat.id', 0));
        $messageId = $updateRecord->message_id ? (int) $updateRecord->message_id : null;

        if (isset(self::RETRY_DELAYS_MINUTES[$nextAttempt])) {
            $delayMinutes = self::RETRY_DELAYS_MINUTES[$nextAttempt];

            $updateRecord->update([
                'status' => 'retry_scheduled',
                'retry_count' => $nextAttempt,
                'next_retry_at' => now()->addMinutes($delayMinutes),
            ]);

            if ($chatId !== 0) {
                $waitText = "⏳ پیام شما با موفقیت در پنل ثبت اولیه شد.\n"
                    . 'سرویس هوش مصنوعی موقتاً شلوغ است؛ الکس تا <b>' . JalaliHelper::toPersianDigits($delayMinutes)
                    . ' دقیقه دیگر</b> به‌صورت خودکار پردازش را تکمیل و همین پیام را بروزرسانی می‌کند 🙏 (تلاش '
                    . JalaliHelper::toPersianDigits($nextAttempt) . ' از ۴)';

                $messenger->editOrReplyAndMirror(
                    $platform,
                    $chatId,
                    $messageId,
                    $updateRecord->bot_reply_message_id,
                    $waitText,
                    false
                );
            }

            return;
        }

        // All automatic retries exhausted
        $updateRecord->update([
            'status' => TelegramUpdate::STATUS_FAILED,
            'next_retry_at' => null,
            'error_message' => 'Max AI retries exhausted',
        ]);

        if ($chatId !== 0) {
            $exhaustedText = "⚠️ متن پیام شما با موفقیت به‌صورت پیش‌نویس در پنل ذخیره شد، اما با وجود ۴ بار تلاش مجدد، سرویس هوش مصنوعی همچنان پاسخ نداد.\n"
                . 'لطفاً پس از پایداری سرویس، در پنل ادمین تکمیل شود یا مجدداً ارسال بفرمایید 🙏';

            $messenger->editOrReplyAndMirror(
                $platform,
                $chatId,
                $messageId,
                $updateRecord->bot_reply_message_id,
                $exhaustedText,
                false
            );
        }
    }

    private function notifyFatalFailure(TelegramUpdate $updateRecord, string $platform, MessengerService $messenger): void
    {
        $chatId = (int) ($updateRecord->chat_id ?: data_get($this->payload, 'message.chat.id', 0));
        $messageId = $updateRecord->message_id ? (int) $updateRecord->message_id : null;

        if ($chatId !== 0) {
            $messenger->editOrReplyAndMirror(
                $platform,
                $chatId,
                $messageId,
                $updateRecord->bot_reply_message_id,
                '⚠️ در پردازش پیام خطای غیرمنتظره‌ای رخ داد. متن پیام شما در لاگ و پنل ثبت شده است.',
                false
            );
        }
    }
}
