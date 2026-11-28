<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Exception;
use Illuminate\Support\Facades\Log;

class SendNewOrderNotificationToAdmins
{
    public function __construct(
        private readonly MessengerService $messenger,
    ) {}

    public function handle(OrderCreated $event): void
    {
        $lines = [
            '🛒 <b>سفارش جدید ثبت شد</b>',
            '',
            '👤 <b>مشتری:</b> ' . TelegramBotService::escape($event->customer->name),
            '📞 <b>تلفن:</b> <code>' . TelegramBotService::escape((string) $event->customer->phone) . '</code>',
        ];

        if ($event->order->items->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '📦 <b>موارد سفارش:</b>';
            foreach ($event->order->items as $item) {
                $productName = TelegramBotService::escape($item->product?->name ?? 'محصول');
                $lines[] = '  • ' . JalaliHelper::toPersianDigits($item->quantity)
                    . " کیلو {$productName} — " . JalaliHelper::formatToman((int) $item->price);
            }
        }

        $status = TelegramBotService::escape(__('status.' . $event->order->status));
        $delivery = $event->order->deliver_type
            ? 'تحویل درب کارگاه'
            : TelegramBotService::escape($event->customer->address?->address ?? 'آدرس ثبت‌نشده');

        $lines[] = '';
        $lines[] = "📌 <b>وضعیت:</b> {$status}";
        $lines[] = "🚚 <b>تحویل:</b> {$delivery}";
        $lines[] = '💰 <b>مبلغ کل:</b> <b>' . JalaliHelper::formatToman((int) $event->order->price) . '</b>';

        try {
            $this->messenger->broadcastToTeam(implode("\n", $lines));
        } catch (Exception $e) {
            Log::error('Failed to broadcast new order notification: ' . $e->getMessage());
        }
    }
}
