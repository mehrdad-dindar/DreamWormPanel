<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Models\WorkShift;
use App\Services\BreedingEngineService;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class FarmShiftEveningReminderCommand extends Command
{
    protected $signature = 'farm:shift-evening-reminder
                            {--dry-run : Print messages without sending}';

    protected $description = 'Send 21:00 PV reminder to tomorrow shift assignees';

    public function handle(BreedingEngineService $engine, MessengerService $messenger): int
    {
        $tomorrow = JalaliHelper::today()->addDay();
        $shifts = WorkShift::with('user')->forDate($tomorrow)->get();

        if ($shifts->isEmpty()) {
            $this->info('No shift scheduled for tomorrow.');

            return self::SUCCESS;
        }

        $forecast = $engine->analyze($tomorrow);
        $bf = $forecast['breeder_fleet'];
        $fi = $forecast['feed_and_inventory'];
        $wf = $forecast['wet_feed'];

        foreach ($shifts as $shift) {
            $user = $shift->user;
            if (! $user) {
                continue;
            }

            $openTasks = Task::open()
                ->where('assignee_id', $user->id)
                ->orderBy('deadline')
                ->limit(5)
                ->get();

            $lines = [
                '🌙 شب بخیر <b>' . TelegramBotService::escape($user->respectfulName() . ' عزیز') . '</b> 🌿',
                "یادآوری دوستانه الکس برای <b>شیفت فردا ({$forecast['jalali_full_date']})</b>:",
                '🕒 <b>نوع شیفت:</b> ' . TelegramBotService::escape(WorkShift::typeLabels()[$shift->shift_type] ?? $shift->shift_type)
                . ' (' . JalaliHelper::toPersianDigits($shift->planned_hours) . ' ساعت)',
            ];

            if ($wf['is_due']) {
                $lines[] = '🥕 <b>خوراک‌دهی تر فردا:</b> ' . TelegramBotService::escape($wf['message']);
            }
            if ($bf['due_harvest_count'] > 0) {
                $lines[] = "🥚 <b>تخم‌گیری فردا:</b> توری‌های {$bf['formatted_due_trays']}";
            }
            if ($bf['needs_sorting_count'] > 0) {
                $lines[] = "🚨 <b>زنده‌مرده‌گیری سیکل ۸:</b> توری‌های {$bf['formatted_sorting_trays']}";
            }
            if ($bf['needs_retirement_count'] > 0) {
                $lines[] = "🛑 <b>خروج سیکل ۱۱:</b> توری‌های {$bf['formatted_retirement_trays']}";
            }
            if ($fi['bran_alert'] !== 'ok') {
                $lines[] = '🌾 <b>هشدار سبوس:</b> موجودی موثر حدود ' . JalaliHelper::toPersianDigits($fi['effective_bran_stock_kg']) . ' کیلوگرم است (نیاز به بررسی خرید).';
            }

            if ($openTasks->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '📌 <b>وظایف باز شما:</b>';
                foreach ($openTasks as $task) {
                    $lines[] = "  • <code>{$task->code}</code> — " . TelegramBotService::escape($task->description);
                }
            }

            $lines[] = '';
            $lines[] = 'فردا در کارگاه موفق و پرانرژی باشید ✨';

            $message = implode("\n", $lines);

            if ($this->option('dry-run')) {
                $this->line("--- PV to {$user->respectfulName()} ---");
                $this->line(strip_tags($message));
                continue;
            }

            $delivered = $messenger->sendDirectToUser($user, $message);

            if (! $delivered) {
                $mention = TelegramBotService::mentionTag($user);
                $messenger->broadcastToTeam(
                    "🌙 {$mention}، فردا نوبت شیفت شماست! (برای دریافت این یادآوری در پیام خصوصی، کافیست یک‌بار در پی‌وی ربات دستور <code>/start</code> را بزنید.)"
                );
            }
        }

        return self::SUCCESS;
    }
}
