<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\WorkShift;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class GenerateWorkShiftsCommand extends Command
{
    protected $signature = 'farm:generate-shifts
                            {--days=30 : Number of days to generate from start date}
                            {--start= : Start date (Jalali YYYY/MM/DD or Gregorian YYYY-MM-DD, defaults to today)}
                            {--start-index=0 : 0=Mehrdad, 1=Kasra, 2=Yousef}';

    protected $description = 'Generate work shift schedule using the 3-day rotation without overwriting manually edited dates';

    public function handle(): int
    {
        $start = $this->option('start')
            ? JalaliHelper::parseDate((string) $this->option('start'))
            : JalaliHelper::today();

        if (! $start) {
            $this->error('فرمت تاریخ شروع معتبر نیست.');

            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $startIndex = max(0, (int) $this->option('start-index')) % 3;

        $mehrdad = User::where('name', 'Mehrdad')->orWhere('persian_name', 'مهرداد')->first();
        $kasra = User::where('name', 'Kasra')->orWhere('persian_name', 'کسرا')->first();
        $yousef = User::where('name', 'Yousef')->orWhere('persian_name', 'یوسف')->first();

        $rotation = [
            ['user' => $mehrdad, 'hours' => 5.0, 'type' => WorkShift::TYPE_REGULAR, 'notes' => 'شیفت ۵ ساعته + هماهنگی اجرایی'],
            ['user' => $kasra, 'hours' => 5.0, 'type' => WorkShift::TYPE_REGULAR, 'notes' => 'شیفت ۵ ساعته + کنترل تولید'],
            ['user' => $yousef, 'hours' => 1.0, 'type' => WorkShift::TYPE_LOGISTICS, 'notes' => 'شیفت تدارکات + امور فوری تولید'],
        ];

        $created = 0;
        $skipped = 0;

        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i);
            $dateStr = $date->toDateString();

            if (WorkShift::whereDate('shift_date', $dateStr)->exists()) {
                $skipped++;
                continue;
            }

            $slot = $rotation[($startIndex + $i) % 3];
            if (! $slot['user']) {
                continue;
            }

            WorkShift::create([
                'shift_date' => $dateStr,
                'user_id' => $slot['user']->id,
                'planned_hours' => $slot['hours'],
                'shift_type' => $slot['type'],
                'is_primary' => true,
                'notes' => $slot['notes'],
            ]);
            $created++;
        }

        $this->info("✅ {$created} شیفت جدید ایجاد شد و {$skipped} روز دارای برنامه قبلی دست‌نخورده باقی ماند.");

        return self::SUCCESS;
    }
}
