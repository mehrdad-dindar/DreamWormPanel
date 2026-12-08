<?php

namespace App\Filament\Resources\Transactions\Widgets;

use App\Models\Transaction;
use App\Support\JalaliHelper;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Cache;

class MonthlyIncomeChart extends ChartWidget
{
    protected ?string $heading = 'نمودار درآمد عملیاتی ۳۰ روز اخیر';
    protected string $color = 'success';
    protected ?int $total = null;

    public function boot(): void
    {
        $startOfMonth = verta()->startMonth()->toCarbon()->timezone(JalaliHelper::TIMEZONE)->toDateString();

        $this->total = (int) Transaction::operationalIncome()
            ->whereDate('transaction_date', '>=', $startOfMonth)
            ->sum('amount');
    }

    public function getDescription(): ?string
    {
        return 'مجموع درآمد عملیاتی ' . verta()->format('F') . ' ماه : ' . JalaliHelper::formatToman((int) $this->total);
    }

    protected function getData(): array
    {
        $end = JalaliHelper::today();
        $start = $end->copy()->subDays(29);

        $data = Cache::remember("monthly-income-chart-data-{$end->toDateString()}", 30, function () use ($start, $end) {
            return Transaction::operationalIncome()
                ->whereDate('transaction_date', '>=', $start->toDateString())
                ->whereDate('transaction_date', '<=', $end->toDateString())
                ->selectRaw('DATE(transaction_date) as day, SUM(amount) as total')
                ->groupBy('day')
                ->orderBy('day')
                ->pluck('total', 'day')
                ->toArray();
        });

        $days = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $days[$date->toDateString()] = 0;
        }

        foreach ($data as $day => $total) {
            $days[$day] = (int) $total;
        }

        $labels = array_map(fn ($item) => verta($item)->format('d F'), array_keys($days));

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'دریافتی عملیاتی',
                    'data' => array_values($days),
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
