<?php

namespace App\Listeners;

use App\Events\WorkSessionCreated;
use App\Models\User;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Exception;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

class SendWorkSessionDetailsToTelegram
{
    use InteractsWithQueue;

    public function __construct(
        private readonly MessengerService $messenger,
    ) {}

    public function handle(WorkSessionCreated $event): void
    {
        $startJalali = JalaliHelper::toJalaliDate($event->workSession->start_time, '%d %B');
        $startTime = JalaliHelper::toJalaliDateTime($event->workSession->start_time, 'H:i');
        $endTime = $event->workSession->end_time
            ? JalaliHelper::toJalaliDateTime($event->workSession->end_time, 'H:i')
            : 'نامشخص';

        $message = implode("\n", [
            '🦺 <b>گزارش‌کار جدید ثبت شد!</b>',
            '',
            '📝 <b>توضیحات:</b>',
            TelegramBotService::escape((string) $event->workSession->description),
            '',
            '👤 <b>ثبت‌کننده:</b> ' . TelegramBotService::escape($event->user->respectfulName()),
            "📅 <b>تاریخ و زمان:</b> {$startJalali} - {$startTime} الی {$endTime} (" . diffHours($event->workSession) . ')',
        ]);

        try {
            $this->messenger->broadcastToTeam($message);

            \Filament\Notifications\Notification::make()
                ->title('اطلاع رسانی گزارش‌کار')
                ->body('گزارش‌کار ثبت شده توسط ' . $event->user->respectfulName() . ' به تلگرام و بله ارسال شد!')
                ->success()
                ->sendToDatabase(User::all(), true)
                ->send();
        } catch (Exception $e) {
            Log::error('Failed to send workSession to messengers: ' . $e->getMessage());
        }
    }
}
