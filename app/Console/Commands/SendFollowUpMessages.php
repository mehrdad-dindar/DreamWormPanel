<?php

namespace App\Console\Commands;

use App\Jobs\SendReminderSms;
use App\Models\Order;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class SendFollowUpMessages extends Command
{
    protected $signature = 'dreamworm:send-follow-up-sms';

    protected $description = 'Send automated 15-day follow-up SMS to customers with valid phone numbers';

    public function handle(): int
    {
        $targetDate = JalaliHelper::today()->subDays(15)->toDateString();

        $orders = Order::with('customer')
            ->whereDate('created_at', $targetDate)
            ->where('status', '!=', 'cancelled')
            ->whereHas('customer', function ($query) {
                $query->whereNotNull('phone')->where('phone', '!=', '');
            })
            ->get()
            ->unique('customer_id');

        foreach ($orders as $order) {
            if ($order->customer) {
                SendReminderSms::dispatch($order->customer);
            }
        }

        info('Fifteen-day reminders dispatched successfully.', [
            'count' => $orders->count(),
            'target_date' => $targetDate,
        ]);

        return self::SUCCESS;
    }
}
