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

    public int $tries = 3;
    public array $backoff = [10, 30, 60];

    public function __construct(
        public int $telegramUpdateId,
        public array $payload,
    ) {}

    public function handle(TelegramCommandRouter $router): void
    {
        $updateRecord = TelegramUpdate::find($this->telegramUpdateId);

        if (! $updateRecord || $updateRecord->status === TelegramUpdate::STATUS_PROCESSED) {
            return;
        }

        $updateRecord->update(['status' => TelegramUpdate::STATUS_PROCESSING]);

        try {
            $router->dispatch(
                platform: (string) ($updateRecord->platform ?: MessengerService::PLATFORM_TELEGRAM),
                hashtag: (string) $updateRecord->hashtag,
                payload: $this->payload
            );

            $updateRecord->update([
                'status' => TelegramUpdate::STATUS_PROCESSED,
                'processed_at' => JalaliHelper::now(),
            ]);
        } catch (Throwable $e) {
            $updateRecord->update([
                'status' => TelegramUpdate::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            Log::error('ProcessTelegramUpdateJob failed', [
                'telegram_update_id' => $this->telegramUpdateId,
                'platform' => $updateRecord->platform,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        $updateRecord = TelegramUpdate::find($this->telegramUpdateId);
        $platform = (string) ($updateRecord?->platform ?: MessengerService::PLATFORM_TELEGRAM);
        $chatId = data_get($this->payload, 'message.chat.id');
        $messageId = data_get($this->payload, 'message.message_id');

        if ($chatId) {
            app(MessengerService::class)->sendToPlatform(
                $platform,
                (int) $chatId,
                '⚠️ در پردازش پیام شما خطای موقتی رخ داد. لطفاً لحظاتی دیگر مجدداً تلاش بفرمایید.',
                $messageId ? (int) $messageId : null
            );
        }
    }
}
