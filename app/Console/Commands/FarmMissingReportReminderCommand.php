<?php

namespace App\Console\Commands;

use App\Models\DailyReport;
use App\Models\WorkShift;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class FarmMissingReportReminderCommand extends Command
{
    protected $signature = 'farm:missing-report-reminder
                            {--dry-run : Check and print reminder without sending}';

    protected $description = 'At 23:59 Asia/Tehran, remind today shift lead if no #گزارش was submitted today';

    public function handle(MessengerService $messenger): int
    {
        $today = JalaliHelper::today();
        $todayStr = $today->toDateString();

        $hasReportToday = DailyReport::query()
            ->whereDate('report_date', $todayStr)
            ->exists();

        if ($hasReportToday) {
            $this->info("Daily report already submitted for {$todayStr}. No reminder needed.");

            return self::SUCCESS;
        }

        $shifts = WorkShift::with('user')->forDate($today)->get();
        $jalaliToday = JalaliHelper::toJalaliDate($today);

        if ($shifts->isEmpty()) {
            $msg = "⏰ <b>یادآوری پایان روز الکس ({$jalaliToday})</b>\n"
                . 'همکاران گرامی، تا این لحظه گزارشی با <code>#گزارش</code> برای امروز ثبت نشده است. در صورت حضور در کارگاه یا ثبت دما/رطوبت، لطفاً گزارش امروز را ارسال بفرمایید 🙏';

            if ($this->option('dry-run')) {
                $this->line(strip_tags($msg));
            } else {
                $messenger->broadcastToTeam($msg);
            }

            return self::SUCCESS;
        }

        $primaryUsers = $shifts->pluck('user')->filter()->unique('id');

        foreach ($primaryUsers as $user) {
            $mention = TelegramBotService::mentionTag($user);
            $pvMessage = "⏰ سلام " . TelegramBotService::escape($user->respectfulName() . ' عزیز') . "\n"
                . "امروز ({$jalaliToday}) نوبت شیفت شما بوده اما هنوز هیچ <code>#گزارش</code> روزانه‌ای در سیستم ثبت نشده است.\n"
                . 'اگر امروز در کارگاه حضور داشتید، لطفاً یک گزارش کوتاه از وضعیت دما، رطوبت، مصرف خوراک و ساعت کارتان با <code>#گزارش</code> در گروه ثبت بفرمایید 🙏';

            if ($this->option('dry-run')) {
                $this->line("--- 23:59 Missing Report Alert to {$user->respectfulName()} ---");
                $this->line(strip_tags($pvMessage));
                continue;
            }

            $delivered = $messenger->sendDirectToUser($user, $pvMessage);

            if (! $delivered) {
                $messenger->broadcastToTeam(
                    "⏰ {$mention}، تا این لحظه برای شیفت امروز ({$jalaliToday}) گزارشی با <code>#گزارش</code> ثبت نشده است؛ در صورت امکان وضعیت امروز را ثبت بفرمایید 🙏"
                );
            }
        }

        return self::SUCCESS;
    }
}
