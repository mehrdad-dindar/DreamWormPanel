<?php

namespace App\Filament\Widgets;

use App\Services\BreedingEngineService;
use App\Support\JalaliHelper;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FarmOperationsStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;
    protected ?string $heading = 'وضعیت عملیاتی و زیستی فارم';

    protected function getStats(): array
    {
        $data = app(BreedingEngineService::class)->analyze();
        $cap = $data['capacity'];
        $bf = $data['breeder_fleet'];
        $fi = $data['feed_and_inventory'];
        $cl = $data['climate'];

        $branRunwayText = $fi['bran_runway_days'] !== null
            ? JalaliHelper::toPersianDigits($fi['bran_runway_days']) . ' روز باقی‌مانده'
            : 'نامشخص';

        $tempText = $cl['avg_temp'] !== null ? JalaliHelper::toPersianDigits($cl['avg_temp']) . '°C' : '—';
        $humText = $cl['avg_humidity'] !== null ? JalaliHelper::toPersianDigits($cl['avg_humidity']) . '%' : '—';

        return [
            Stat::make('ظرفیت سالن (۱,۶۰۰ سینی)', JalaliHelper::toPersianDigits($cap['used_trays']) . ' / ' . JalaliHelper::toPersianDigits($cap['total_capacity']))
                ->description('اشغال سالن: ' . JalaliHelper::toPersianDigits($cap['utilization_pct']) . '% | خالی: ' . JalaliHelper::toPersianDigits($cap['free_trays']))
                ->color($cap['utilization_pct'] >= 90 ? 'warning' : 'success'),

            Stat::make('ناوگان مولد (۵۰ توری)', JalaliHelper::toPersianDigits($bf['active_boxes']) . ' / ' . JalaliHelper::toPersianDigits($bf['target_boxes']))
                ->description('خالی: ' . JalaliHelper::toPersianDigits($bf['empty_boxes']) . ' | تخم‌گیری امروز: ' . JalaliHelper::toPersianDigits($bf['due_harvest_count']))
                ->color($bf['empty_boxes'] > 5 ? 'warning' : 'success'),

            Stat::make('موجودی موثر سبوس', JalaliHelper::toPersianDigits($fi['effective_bran_stock_kg']) . ' کیلو')
                ->description("Bran Runway: {$branRunwayText}")
                ->color($fi['bran_alert'] === 'ok' ? 'success' : 'danger'),

            Stat::make('اقلیم ۳ روزه سالن', "دما {$tempText} | رطوبت {$humText}")
                ->description($cl['temp_status'] === 'optimal' && $cl['humidity_status'] === 'optimal' ? 'شرایط مطلوب (۲۵-۲۸°C)' : 'نیازمند بررسی هشدار اقلیمی')
                ->color($cl['temp_status'] === 'optimal' && $cl['humidity_status'] === 'optimal' ? 'success' : 'warning'),
        ];
    }
}
