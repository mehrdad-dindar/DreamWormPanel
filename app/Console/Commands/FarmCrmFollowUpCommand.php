<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\User;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class FarmCrmFollowUpCommand extends Command
{
    protected $signature = 'farm:crm-follow-up
                            {--dry-run : Print CRM follow-up alerts without sending}';

    protected $description = 'Notify sales lead (Yousef) about repeat customers at day 20 and day 35 after their latest order';

    public function handle(MessengerService $messenger): int
    {
        $today = JalaliHelper::today();
        $day20Date = $today->copy()->subDays(20)->toDateString();
        $day35Date = $today->copy()->subDays(35)->toDateString();

        // Find customers whose LATEST non-cancelled order was exactly 20 or 35 days ago
        $customers = User::role('customer')
            ->with(['orders' => fn ($q) => $q->where('status', '!=', 'cancelled')->with('items.product')->latest('created_at')])
            ->whereHas('orders', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->get();

        $dueList = [];

        foreach ($customers as $customer) {
            $latestOrder = $customer->orders->first();
            if (! $latestOrder) {
                continue;
            }

            $latestDate = $latestOrder->created_at->timezone(JalaliHelper::TIMEZONE)->toDateString();
            if ($latestDate !== $day20Date && $latestDate !== $day35Date) {
                continue;
            }

            $daysAgo = $latestDate === $day20Date ? 20 : 35;
            $itemsSummary = implode(' و ', $latestOrder->getOrderItems()) ?: 'محصول کارگاه';

            $dueList[] = [
                'customer' => $customer,
                'days_ago' => $daysAgo,
                'latest_order' => $latestOrder,
                'items_summary' => $itemsSummary,
                'total_orders' => $customer->orders->count(),
                'lifetime_spend' => (int) $customer->orders->sum('price'),
            ];
        }

        if (empty($dueList)) {
            $this->info('No repeat-customer CRM follow-ups due today.');

            return self::SUCCESS;
        }

        $salesLead = User::role(User::ROLE_SALES)->first()
            ?? User::where('name', 'Yousef')->first();

        $targetMention = $salesLead
            ? TelegramBotService::mentionTag($salesLead)
            : 'مسئول محترم فروش';

        $lines = [
            "📞 <b>فرصت‌های پیگیری و فروش مجدد امروز (CRM)</b> — {$targetMention}",
            'مشتریان زیر ۲۰ یا ۳۵ روز از آخرین خریدشان گذشته و هنوز سفارش جدید ثبت نکرده‌اند:',
            '',
        ];

        foreach ($dueList as $entry) {
            /** @var User $c */
            $c = $entry['customer'];
            $vipBadge = $entry['total_orders'] >= 2 ? ' ⭐(مشتری وفادار)' : '';
            $phoneText = filled($c->phone) ? "<code>{$c->phone}</code>" : 'بدون شماره';
            $daysPersian = JalaliHelper::toPersianDigits($entry['days_ago']);

            $lines[] = '• <b>' . TelegramBotService::escape($c->name) . "</b>{$vipBadge} | {$phoneText}";
            $lines[] = "  🛒 آخرین خرید ({$daysPersian} روز پیش): "
                . TelegramBotService::escape($entry['items_summary'])
                . ' — ' . JalaliHelper::formatToman((int) $entry['latest_order']->price);
        }

        $lines[] = '';
        $lines[] = '<i>💡 پیشنهاد الکس: یک پیام کوتاه یا تماس احوال‌پرسی برای اطلاع از موجودی فعلی‌شان بگیرید؛ خرید مجدد معمولاً در همین بازه انجام می‌شود!</i>';

        $message = implode("\n", $lines);

        if ($this->option('dry-run')) {
            $this->line(strip_tags($message));

            return self::SUCCESS;
        }

        $sentPv = $salesLead ? $messenger->sendDirectToUser($salesLead, $message) : false;
        if (! $sentPv) {
            $messenger->broadcastToTeam($message);
        }

        $this->info('CRM follow-up summary sent (' . count($dueList) . ' customers).');

        return self::SUCCESS;
    }
}
