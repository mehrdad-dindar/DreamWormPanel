<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\DailyReport;
use App\Models\InventoryMovement;
use App\Models\Transaction;
use App\Support\JalaliHelper;
use Carbon\Carbon;

class CostAnalysisService
{
    public const DRIED_CONVERSION_RATIO = 2.6;

    public function analyze(int $days = 30): array
    {
        $end = JalaliHelper::today();
        $start = $end->copy()->subDays(max(1, $days) - 1);
        $startStr = $start->toDateString();
        $endStr = $end->toDateString();

        // 1. Operational expenses (excluding superworm trading purchases so mealworm unit cost stays pure)
        $expenses = Transaction::query()
            ->operationalExpense()
            ->whereDate('transaction_date', '>=', $startStr)
            ->whereDate('transaction_date', '<=', $endStr)
            ->where(function ($q) {
                $q->whereNull('category')->orWhere('category', '!=', 'خرید سوپرورم');
            })
            ->get();

        $branExpense = (int) $expenses->where('category', 'خرید سبوس')->sum('amount');
        $wetFeedExpense = (int) $expenses->where('category', 'خرید هویج')->sum('amount');
        $laborExpense = (int) $expenses->where('category', 'حقوق و دستمزد')->sum('amount');
        $energyExpense = (int) $expenses->where('category', 'قبوض و انرژی')->sum('amount');
        $logisticsExpense = (int) $expenses->where('category', 'سوخت و بنزین')->sum('amount');
        $packagingExpense = (int) $expenses->where('category', 'بسته‌بندی و ملزومات')->sum('amount');
        $otherExpense = (int) $expenses->whereNotIn('category', [
            'خرید سبوس', 'خرید هویج', 'حقوق و دستمزد', 'قبوض و انرژی', 'سوخت و بنزین', 'بسته‌بندی و ملزومات',
        ])->sum('amount');

        $totalMealwormExpense = $branExpense + $wetFeedExpense + $laborExpense + $energyExpense + $logisticsExpense + $packagingExpense + $otherExpense;

        // Byproduct credit (frass sales in the same window)
        $frassIncome = (int) Transaction::query()
            ->operationalIncome()
            ->where('category', 'فروش فراس')
            ->whereDate('transaction_date', '>=', $startStr)
            ->whereDate('transaction_date', '<=', $endStr)
            ->sum('amount');

        $netMealwormCost = max(0, $totalMealwormExpense - $frassIncome);

        // 2. Harvested larvae kg & consumed bran kg
        $reports = DailyReport::query()
            ->whereDate('report_date', '>=', $startStr)
            ->whereDate('report_date', '<=', $endStr)
            ->get();

        $larvaeKg = round((float) $reports->sum('larvae_harvested_kg'), 2);
        if ($larvaeKg <= 0) {
            $larvaeKg = round((float) Batch::query()
                ->where('status', Batch::STATUS_HARVESTED)
                ->whereBetween('updated_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
                ->sum('harvested_larvae_kg'), 2);
        }

        $frassKg = round((float) $reports->sum('frass_kg'), 2);
        $branConsumedKg = round((float) $reports->sum('bran_kg'), 2);

        $grossCostPerKg = $larvaeKg > 0 ? (int) round($totalMealwormExpense / $larvaeKg) : null;
        $netCostPerKg = $larvaeKg > 0 ? (int) round($netMealwormCost / $larvaeKg) : null;
        $estimatedDriedCostPerKg = $netCostPerKg !== null ? (int) round($netCostPerKg * self::DRIED_CONVERSION_RATIO) : null;

        // 3. Average purchased bran price per kg (last 90 days)
        $avgBranPricePerKg = $this->calculateAverageBranPricePerKg($end);

        // 4. Overhead per tray-day & Batch-Level Costing for harvested batches
        $activeTraysAvg = max(1, app(BreedingEngineService::class)->analyze($end)['capacity']['used_trays']);
        $nonBranOverhead = $totalMealwormExpense - $branExpense;
        $overheadPerTrayDay = $days > 0 ? ($nonBranOverhead / ($activeTraysAvg * $days)) : 0;

        $harvestedBatches = Batch::query()
            ->where('status', Batch::STATUS_HARVESTED)
            ->where('harvested_larvae_kg', '>', 0)
            ->latest('updated_at')
            ->limit(10)
            ->get()
            ->map(function (Batch $batch) use ($avgBranPricePerKg, $overheadPerTrayDay) {
                $starterBranPerTray = (float) config('farm.units.starter_fresh_bran_per_tray_kg', 1.0);
                // Starter bran + ~1 recharge pass over cycle
                $estDirectBranKg = round($batch->actual_boxes * $starterBranPerTray * 2, 1);
                $estDirectBranCost = $avgBranPricePerKg ? (int) round($estDirectBranKg * $avgBranPricePerKg) : 0;

                $cycleDays = max(30, $batch->daysSinceEggDate($batch->updated_at));
                $estOverheadCost = (int) round($batch->actual_boxes * $cycleDays * $overheadPerTrayDay);
                $totalBatchCost = $estDirectBranCost + $estOverheadCost;

                $larvaeKg = (float) $batch->harvested_larvae_kg;
                $unitCost = $larvaeKg > 0 ? (int) round($totalBatchCost / $larvaeKg) : null;

                return [
                    'batch_number' => $batch->batch_number,
                    'boxes' => $batch->actual_boxes,
                    'cycle_days' => $cycleDays,
                    'harvested_larvae_kg' => $larvaeKg,
                    'frass_kg' => (float) ($batch->frass_kg ?? 0),
                    'est_bran_cost' => $estDirectBranCost,
                    'est_overhead_cost' => $estOverheadCost,
                    'total_est_cost' => $totalBatchCost,
                    'est_cost_per_kg' => $unitCost,
                ];
            })->all();

        return [
            'period' => [
                'days' => $days,
                'start_jalali' => JalaliHelper::toJalaliDate($start),
                'end_jalali' => JalaliHelper::toJalaliDate($end),
            ],
            'expenses' => [
                'bran' => $branExpense,
                'wet_feed' => $wetFeedExpense,
                'labor' => $laborExpense,
                'energy' => $energyExpense,
                'logistics' => $logisticsExpense,
                'packaging' => $packagingExpense,
                'other' => $otherExpense,
                'total' => $totalMealwormExpense,
                'frass_credit' => $frassIncome,
                'net_cost' => $netMealwormCost,
            ],
            'production' => [
                'larvae_kg' => $larvaeKg,
                'frass_kg' => $frassKg,
                'bran_consumed_kg' => $branConsumedKg,
                'fcr' => ($larvaeKg > 0 && $branConsumedKg > 0) ? round($branConsumedKg / $larvaeKg, 2) : null,
            ],
            'unit_costs' => [
                'gross_per_kg' => $grossCostPerKg,
                'net_per_kg' => $netCostPerKg,
                'dried_est_per_kg' => $estimatedDriedCostPerKg,
                'avg_bran_price_per_kg' => $avgBranPricePerKg,
            ],
            'batches' => $harvestedBatches,
        ];
    }

    private function calculateAverageBranPricePerKg(Carbon $end): ?int
    {
        $from = $end->copy()->subDays(90)->toDateString();
        $to = $end->toDateString();

        $totalBranExpense = (int) Transaction::query()
            ->operationalExpense()
            ->where('category', 'خرید سبوس')
            ->whereDate('transaction_date', '>=', $from)
            ->whereDate('transaction_date', '<=', $to)
            ->sum('amount');

        $totalBranInKg = (float) InventoryMovement::query()
            ->where('item', InventoryMovement::ITEM_BRAN)
            ->where('movement_type', InventoryMovement::TYPE_IN)
            ->whereDate('movement_date', '>=', $from)
            ->whereDate('movement_date', '<=', $to)
            ->sum('quantity_kg');

        if ($totalBranExpense <= 0 || $totalBranInKg <= 0) {
            return null;
        }

        return (int) round($totalBranExpense / $totalBranInKg);
    }
}
