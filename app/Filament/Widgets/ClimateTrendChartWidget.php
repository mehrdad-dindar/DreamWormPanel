<?php

namespace App\Filament\Widgets;

use App\Models\DailyReport;
use App\Support\JalaliHelper;
use Filament\Widgets\ChartWidget;

class ClimateTrendChartWidget extends ChartWidget
{
    protected static ?int $sort = 3;
    protected ?string $heading = 'روند ۱۴ روزه دما و رطوبت سالن';

    protected function getData(): array
    {
        $today = JalaliHelper::today();
        $start = $today->copy()->subDays(13);

        $reports = DailyReport::query()
            ->whereDate('report_date', '>=', $start->toDateString())
            ->whereDate('report_date', '<=', $today->toDateString())
            ->get()
            ->groupBy(fn ($r) => $r->report_date->toDateString());

        $labels = [];
        $temps = [];
        $hums = [];

        for ($d = $start->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $labels[] = JalaliHelper::toJalaliDate($d, 'm/d');
            $dayReports = $reports->get($key);
            $temps[] = $dayReports ? round((float) $dayReports->whereNotNull('temperature')->avg('temperature'), 1) : null;
            $hums[] = $dayReports ? round((float) $dayReports->whereNotNull('humidity')->avg('humidity'), 1) : null;
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'دما (°C)',
                    'data' => $temps,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                ],
                [
                    'label' => 'رطوبت (%)',
                    'data' => $hums,
                    'borderColor' => '#0ea5e9',
                    'backgroundColor' => 'rgba(14, 165, 233, 0.15)',
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
