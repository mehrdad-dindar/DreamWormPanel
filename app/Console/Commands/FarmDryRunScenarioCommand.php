<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\BreederTray;
use App\Models\DailyReport;
use App\Models\InventoryMovement;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class FarmDryRunScenarioCommand extends Command
{
    protected $signature = 'farm:dry-run-scenario';

    protected $description = 'Populate a realistic local farm dataset and run full dry-run diagnostics and reports';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('این دستور امنیتی فقط در محیط local یا testing قابل اجراست.');

            return self::FAILURE;
        }

        $today = JalaliHelper::today();
        $todayStr = $today->toDateString();

        $mehrdad = User::where('name', 'Mehrdad')->first();
        $kasra = User::where('name', 'Kasra')->first();
        $yousef = User::where('name', 'Yousef')->first();

        if (! $mehrdad || ! $kasra || ! $yousef) {
            $this->error('لطفاً ابتدا php artisan migrate:fresh --seed را اجرا کنید.');

            return self::FAILURE;
        }

        // Ensure messenger IDs exist locally for testing
        if (! $mehrdad->telegram_id) {
            $mehrdad->update(['telegram_id' => 100001, 'bale_id' => 200001]);
        }
        if (! $kasra->telegram_id) {
            $kasra->update(['telegram_id' => 100002, 'bale_id' => 200002]);
        }
        if (! $yousef->telegram_id) {
            $yousef->update(['telegram_id' => 100003, 'bale_id' => 200003]);
        }

        $this->info('1) در حال تنظیم ناوگان ۵۰ توری مولد (سناریوی واقعی در همه سیکل‌ها)...');
        // Trays 1..15: cycle 2 (300g), egg harvest due TODAY
        BreederTray::whereBetween('tray_number', [1, 15])->update([
            'status' => BreederTray::STATUS_ACTIVE,
            'egg_harvest_count' => 2,
            'grams_per_tray' => 300,
            'stocked_at' => $today->copy()->subDays(15)->toDateString(),
            'last_egg_harvest_at' => $today->copy()->subDays(5)->toDateString(),
            'next_egg_harvest_at' => $todayStr,
        ]);

        // Trays 16..25: cycle 7 (300g), due TODAY -> will reach cycle 8 on next harvest
        BreederTray::whereBetween('tray_number', [16, 25])->update([
            'status' => BreederTray::STATUS_ACTIVE,
            'egg_harvest_count' => 7,
            'grams_per_tray' => 300,
            'stocked_at' => $today->copy()->subDays(40)->toDateString(),
            'last_egg_harvest_at' => $today->copy()->subDays(5)->toDateString(),
            'next_egg_harvest_at' => $todayStr,
        ]);

        // Trays 26..30: cycle 8 (needs live/dead sorting & 400g consolidation TODAY)
        BreederTray::whereBetween('tray_number', [26, 30])->update([
            'status' => BreederTray::STATUS_SORTING,
            'egg_harvest_count' => 8,
            'grams_per_tray' => 300,
            'stocked_at' => $today->copy()->subDays(45)->toDateString(),
            'last_egg_harvest_at' => $todayStr,
            'next_egg_harvest_at' => $today->copy()->addDays(5)->toDateString(),
        ]);

        // Trays 31..38: cycle 9 (400g), harvest in 2 days
        BreederTray::whereBetween('tray_number', [31, 38])->update([
            'status' => BreederTray::STATUS_ACTIVE,
            'egg_harvest_count' => 9,
            'grams_per_tray' => 400,
            'stocked_at' => $today->copy()->subDays(50)->toDateString(),
            'last_egg_harvest_at' => $today->copy()->subDays(3)->toDateString(),
            'next_egg_harvest_at' => $today->copy()->addDays(2)->toDateString(),
        ]);

        // Trays 39..44: cycle 11 (needs mandatory retirement TODAY)
        BreederTray::whereBetween('tray_number', [39, 44])->update([
            'status' => BreederTray::STATUS_ACTIVE,
            'egg_harvest_count' => 11,
            'grams_per_tray' => 400,
            'stocked_at' => $today->copy()->subDays(60)->toDateString(),
            'last_egg_harvest_at' => $todayStr,
            'next_egg_harvest_at' => null,
        ]);

        // Trays 45..50: empty (6 empty trays)
        BreederTray::whereBetween('tray_number', [45, 50])->update([
            'status' => BreederTray::STATUS_EMPTY,
            'egg_harvest_count' => 0,
            'grams_per_tray' => 0,
            'stocked_at' => null,
            'last_egg_harvest_at' => null,
            'next_egg_harvest_at' => null,
        ]);

        $this->info('2) در حال ثبت بچ‌های پرورشی در مراحل مختلف چرخه زیستی...');
        Batch::updateOrCreate(['batch_number' => 101], [
            'stage' => Batch::STAGE_EGG_MICRO,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $today->copy()->subDays(29)->toDateString(),
            'stage_started_at' => $today->copy()->subDays(29)->toDateString(),
            'actual_boxes' => 40,
            'expected_harvest_date' => $today->copy()->addDays(41)->toDateString(),
            'created_by' => $kasra->id,
        ]);

        Batch::updateOrCreate(['batch_number' => 102], [
            'stage' => Batch::STAGE_LARVAE,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $today->copy()->subDays(49)->toDateString(),
            'stage_started_at' => $today->copy()->subDays(21)->toDateString(), // 21d sift due today
            'actual_boxes' => 180,
            'expected_harvest_date' => $today->copy()->addDays(21)->toDateString(),
            'created_by' => $kasra->id,
        ]);

        Batch::updateOrCreate(['batch_number' => 103], [
            'stage' => Batch::STAGE_LARVAE,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $today->copy()->subDays(74)->toDateString(),
            'stage_started_at' => $today->copy()->subDays(46)->toDateString(), // 45-48d split window
            'actual_boxes' => 220,
            'expected_harvest_date' => $today->copy()->addDays(15)->toDateString(),
            'created_by' => $kasra->id,
        ]);

        Batch::updateOrCreate(['batch_number' => 104], [
            'stage' => Batch::STAGE_LARVAE,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $today->copy()->subDays(104)->toDateString(),
            'stage_started_at' => $today->copy()->subDays(76)->toDateString(), // >=75d harvest/pupation ready
            'actual_boxes' => 160,
            'expected_harvest_date' => $todayStr,
            'created_by' => $kasra->id,
        ]);

        Batch::updateOrCreate(['batch_number' => 105], [
            'stage' => Batch::STAGE_PUPA,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $today->copy()->subDays(8)->toDateString(),
            'stage_started_at' => $today->copy()->subDays(8)->toDateString(), // >=7d emergence ready
            'actual_boxes' => 4,
            'pupa_weight_grams' => 1400,
            'pupa_quality' => Batch::PUPA_QUALITY_HIGH,
            'created_by' => $kasra->id,
        ]);

        $this->info('3) در حال ثبت گزارش‌های ۳ روز اخیر (شامل تست هشدار دمای زیر ۲۵ درجه و FCR)...');
        $reportFixtures = [
            ['offset' => 2, 'user' => $mehrdad, 'temp' => 24.2, 'hum' => 58.0, 'bran' => 50, 'carrot' => 40, 'larvae' => 25, 'frass' => 60],
            ['offset' => 1, 'user' => $kasra, 'temp' => 24.4, 'hum' => 59.5, 'bran' => 55, 'carrot' => 40, 'larvae' => 30, 'frass' => 70],
            ['offset' => 0, 'user' => $yousef, 'temp' => 24.6, 'hum' => 60.0, 'bran' => 0, 'carrot' => 0, 'larvae' => 0, 'frass' => 0],
        ];

        foreach ($reportFixtures as $f) {
            $dateStr = $today->copy()->subDays($f['offset'])->toDateString();
            DailyReport::updateOrCreate(
                ['report_date' => $dateStr, 'user_id' => $f['user']->id],
                [
                    'platform' => 'bale',
                    'bran_kg' => $f['bran'],
                    'carrot_kg' => $f['carrot'],
                    'larvae_harvested_kg' => $f['larvae'],
                    'frass_kg' => $f['frass'],
                    'temperature' => $f['temp'],
                    'humidity' => $f['hum'],
                    'mortality_status' => 'normal',
                    'notes' => 'داده آزمایشی سناریوی Dry-Run',
                ]
            );
        }

        $this->info('4) در حال تنظیم موجودی سبوس (زیر ۷ روز برای تست هشدار قرمز Bran Runway)...');
        Artisan::call('farm:set-bran-stock', ['kg' => 280, '--notes' => 'تست سناریوی Dry-Run']);

        $this->info('5) در حال ثبت تراکنش‌های مالی هفته (با تفکیک آورده و برداشت شرکا)...');
        $txFixtures = [
            ['user_id' => $yousef->id, 'type' => Transaction::TYPE_INCOME, 'amount' => 12500000, 'category' => 'فروش لارو زنده', 'desc' => 'فروش ۵۰ کیلو لارو زنده'],
            ['user_id' => $yousef->id, 'type' => Transaction::TYPE_INCOME, 'amount' => 3200000, 'category' => 'فروش فراس', 'desc' => 'فروش ۳۲۰ کیلو فراس'],
            ['user_id' => $yousef->id, 'type' => Transaction::TYPE_EXPENSE, 'amount' => 4800000, 'category' => 'خرید سبوس', 'desc' => 'خرید ۱۰ گونی سبوس گندم'],
            ['user_id' => $yousef->id, 'type' => Transaction::TYPE_EXPENSE, 'amount' => 1100000, 'category' => 'سوخت و بنزین', 'desc' => 'هزینه حمل و تدارکات'],
            ['user_id' => $mehrdad->id, 'type' => Transaction::TYPE_CAPITAL_INJECTION, 'amount' => 20000000, 'category' => 'تامین سرمایه / تنخواه', 'desc' => 'تزریق سرمایه توسعه سینی‌ها'],
            ['user_id' => $kasra->id, 'type' => Transaction::TYPE_PARTNER_WITHDRAWAL, 'amount' => 2000000, 'category' => 'برداشت شریک', 'desc' => 'برداشت علی‌الحساب'],
        ];

        foreach ($txFixtures as $idx => $tx) {
            Transaction::updateOrCreate(
                ['description' => $tx['desc'], 'transaction_date' => $todayStr],
                [
                    'user_id' => $tx['user_id'],
                    'type' => $tx['type'],
                    'amount' => $tx['amount'],
                    'category' => $tx['category'],
                    'source' => 'panel',
                    'platform' => 'bale',
                ]
            );
        }

        $this->info('6) در حال ثبت وظایف، ساعات حضور و شیفت ماهانه...');
        Task::updateOrCreate(['code' => 'T-9001'], [
            'task_type' => Task::TYPE_PERIODIC,
            'assigned_by' => $mehrdad->id,
            'accountable_id' => $kasra->id,
            'assignee_id' => $mehrdad->id,
            'assignee_name' => 'مهرداد',
            'description' => 'تخم‌گیری توری‌های ۱ تا ۲۵ و ثبت سینی‌های جدید',
            'deadline' => $todayStr,
            'status' => Task::STATUS_PENDING,
        ]);

        Task::updateOrCreate(['code' => 'T-9002'], [
            'task_type' => Task::TYPE_DAILY,
            'assigned_by' => $mehrdad->id,
            'accountable_id' => $mehrdad->id,
            'assignee_id' => $yousef->id,
            'assignee_name' => 'یوسف',
            'description' => 'پیگیری خرید فوری ۲۰ گونی سبوس گندم',
            'deadline' => $today->copy()->subDay()->toDateString(), // overdue
            'status' => Task::STATUS_PENDING,
        ]);

        Task::updateOrCreate(['code' => 'TB-9003'], [
            'task_type' => Task::TYPE_PROJECT,
            'assigned_by' => $mehrdad->id,
            'accountable_id' => $kasra->id,
            'assignee_id' => $kasra->id,
            'assignee_name' => 'کسرا',
            'description' => 'انتخاب سینی‌های باکیفیت بچ ۱۰۴ برای شفیره‌گیری',
            'deadline' => $todayStr,
            'status' => Task::STATUS_COMPLETED,
            'completed_by' => $kasra->id,
            'completed_at' => JalaliHelper::now(),
        ]);

        WorkSession::firstOrCreate(
            ['user_id' => $mehrdad->id, 'start_time' => $today->copy()->setTime(9, 0)],
            ['end_time' => $today->copy()->setTime(14, 0), 'description' => 'شیفت کارگاه + کنترل مالی']
        );

        Artisan::call('farm:generate-shifts', ['--days' => 30, '--start-index' => 0]);

        $this->newLine();
        $this->warn('================= خروجی تست ۱: farm:diagnose =================');
        $this->call('farm:diagnose');

        $this->newLine();
        $this->warn('================= خروجی تست ۲: farm:morning-brief --dry-run =================');
        $this->call('farm:morning-brief', ['--dry-run' => true]);

        $this->newLine();
        $this->warn('================= خروجی تست ۳: farm:weekly-investor-report --dry-run =================');
        $this->call('farm:weekly-investor-report', ['--dry-run' => true]);

        $this->newLine();
        $this->info('✅ سناریوی Dry-Run با موفقیت اجرا شد! اکنون می‌توانید وارد پنل /admin شوید و ویجت‌ها و جداول را هم بررسی کنید.');

        return self::SUCCESS;
    }
}
