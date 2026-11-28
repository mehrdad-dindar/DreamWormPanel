<?php

namespace App\Filament\Widgets;

use App\Models\BreederTray;
use Filament\Widgets\ChartWidget;

class BreederFleetCycleChartWidget extends ChartWidget
{
    protected static ?int $sort = 4;
    protected ?string $heading = 'توزیع وضعیت ۵۰ توری مولد بر اساس سیکل تخم‌ریزی';

    protected function getData(): array
    {
        $trays = BreederTray::all();

        $empty = $trays->where('status', BreederTray::STATUS_EMPTY)->count();
        $inUse = $trays->whereIn('status', [BreederTray::STATUS_ACTIVE, BreederTray::STATUS_SORTING]);

        $early = $inUse->whereBetween('egg_harvest_count', [0, 4])->count();
        $mid = $inUse->whereBetween('egg_harvest_count', [5, 8])->count();
        $late = $inUse->whereBetween('egg_harvest_count', [9, 11])->count();

        return [
            'labels' => [
                'خالی (آماده سوسک جوان)',
                'سیکل ۰ تا ۴ (۳۰۰g)',
                'سیکل ۵ تا ۸ (نزدیک زنده‌مرده‌گیری)',
                'سیکل ۹ تا ۱۱ (۴۰۰g - نزدیک خروج)',
            ],
            'datasets' => [
                [
                    'label' => 'تعداد توری',
                    'data' => [$empty, $early, $mid, $late],
                    'backgroundColor' => ['#94a3b8', '#22c55e', '#f59e0b', '#ef4444'],
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
