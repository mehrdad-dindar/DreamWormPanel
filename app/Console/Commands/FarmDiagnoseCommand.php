<?php

namespace App\Console\Commands;

use App\Services\BreedingEngineService;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class FarmDiagnoseCommand extends Command
{
    protected $signature = 'farm:diagnose {--date= : Optional reference date (Jalali or Gregorian)}';

    protected $description = 'Run deterministic BreedingEngineService diagnostics and print a full farm health snapshot';

    public function handle(BreedingEngineService $engine): int
    {
        $date = $this->option('date') ? JalaliHelper::parseDate((string) $this->option('date')) : null;
        $report = $engine->analyze($date);

        $this->info("=== گزارش تشخیصی موتور بیولوژیک کرم رویایی ({$report['jalali_full_date']}) ===");

        // Shifts
        $this->newLine();
        $this->comment('1) شیفت امروز:');
        if ($report['shifts']['has_schedule']) {
            foreach ($report['shifts']['items'] as $s) {
                $this->line("  • {$s['name']} | {$s['shift_type_label']} ({$s['planned_hours']} ساعت)");
            }
        } else {
            $this->warn('  • برنامه شیفتی برای امروز ثبت نشده است (اجرای php artisan farm:generate-shifts).');
        }

        // Capacity
        $cap = $report['capacity'];
        $this->newLine();
        $this->comment("2) ظرفیت سالن: {$cap['used_trays']}/{$cap['total_capacity']} سینی ({$cap['utilization_pct']}%) | خالی: {$cap['free_trays']}");
        $this->line("  • تخم و ریزلارو: {$cap['breakdown']['egg_micro']} | لارو: {$cap['breakdown']['larvae']} | شفیره: {$cap['breakdown']['pupa']} | مولد: {$cap['breakdown']['beetle']}");

        // Breeder Fleet
        $bf = $report['breeder_fleet'];
        $this->newLine();
        $this->comment("3) ناوگان ۵۰ توری مولد: {$bf['active_boxes']}/{$bf['target_boxes']} فعال | خالی: {$bf['empty_boxes']} (توری‌های {$bf['formatted_empty_trays']})");
        $this->line("  • تراکم ۳۰۰ گرمی: {$bf['standard_300g_count']} توری | ۴۰۰ گرمی (سیکل ۹-۱۱): {$bf['late_400g_count']} توری");
        $this->line("  • نوبت تخم‌گیری امروز: {$bf['due_harvest_count']} توری ({$bf['formatted_due_trays']}) | تاخیری: {$bf['overdue_harvest_count']}");
        $this->line("  • نیازمند زنده‌مرده‌گیری (سیکل ۸): {$bf['needs_sorting_count']} ({$bf['formatted_sorting_trays']})");
        $this->line("  • نیازمند خروج (سیکل ۱۱): {$bf['needs_retirement_count']} ({$bf['formatted_retirement_trays']})");

        // Pupation Pipeline
        $pp = $report['pupation_pipeline'];
        $this->newLine();
        $this->comment("4) پیش‌بینی معکوس شفیره‌گیری ({$pp['lookahead_days']} روز آینده):");
        $this->line("  • نیاز کل توری جایگزین: {$pp['total_trays_needed']} (خالی فعلی: {$pp['empty_now']} + خروجی سیکل ۱۱: {$pp['retiring_within_window']} + ریزش سیکل ۸: {$pp['expected_cycle8_shrinkage']})");
        $this->line("  • شفیره فعال در راه: {$pp['active_pupa_grams']} گرم (معادل {$pp['pipeline_supply_trays']} توری)");
        $this->line("  • کسری خالص نیازمند شفیره‌گیری: {$pp['net_deficit_trays']} توری ← معادل {$pp['needed_pupa_kg']} کیلوگرم شفیره");

        // Climate
        $cl = $report['climate'];
        $this->newLine();
        $this->comment("5) اقلیم {$cl['rolling_days']} روزه: دما=" . ($cl['avg_temp'] ?? '—') . '°C | رطوبت=' . ($cl['avg_humidity'] ?? '—') . '%');
        foreach ($cl['alerts'] as $alert) {
            $this->warn("  ! {$alert}");
        }

        // Feed & Bran Runway
        $fi = $report['feed_and_inventory'];
        $this->newLine();
        $this->comment("6) انبار سبوس و تخمین مصرف روزانه (منبع نرخ: {$fi['rate_source']}):");
        $this->line("  • موجودی ثبت‌شده: {$fi['logged_bran_stock_kg']}kg | کسر تخمینی روزهای بدون گزارش: {$fi['estimated_unlogged_bran_kg']}kg | موجودی موثر: {$fi['effective_bran_stock_kg']}kg");
        $this->line("  • مصرف روزانه سبوس: {$fi['active_daily_bran_rate_kg']}kg/day | Bran Runway: " . ($fi['bran_runway_days'] ?? '—') . " روز ({$fi['bran_alert']})");
        $this->line("  • تخمین مصرف روزانه خوراک تر: هویج {$fi['estimated_daily_carrot_kg']}kg یا تفاله هویج {$fi['estimated_daily_carrot_pulp_kg']}kg");

        // Batch Actions
        $this->newLine();
        $this->comment('7) اقدامات بیولوژیک بچ‌های پرورشی:');
        foreach ($report['batch_actions'] as $key => $items) {
            if (! empty($items)) {
                $list = collect($items)->map(fn ($i) => "#{$i['batch_number']} ({$i['days']}d/{$i['boxes']}t)")->implode('، ');
                $this->line("  • {$key}: {$list}");
            }
        }

        // Tasks
        $this->newLine();
        $this->comment("8) وظایف باز: {$report['tasks']['open_count']} مورد (معوق: {$report['tasks']['overdue_count']})");

        return self::SUCCESS;
    }
}
