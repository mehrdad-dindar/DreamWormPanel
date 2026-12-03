<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BreederTray;
use App\Models\DailyReport;
use App\Models\InventoryMovement;
use App\Models\Task;
use App\Models\WorkShift;
use App\Support\JalaliHelper;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BreedingEngineService
{
    public function analyze(?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? JalaliHelper::today())->copy()->startOfDay();

        $activeBatches = Batch::active()->orderBy('batch_number')->get();
        $allTrays = BreederTray::orderBy('tray_number')->get();

        $capacity = $this->analyzeCapacity($activeBatches, $allTrays);
        $breederFleet = $this->analyzeBreederFleet($allTrays, $today);
        $pupationPipeline = $this->analyzePupationPipeline($activeBatches, $allTrays, $today);
        $batchActions = $this->analyzeBatchActions($activeBatches, $today);
        $climate = $this->analyzeClimate($today);
        $wetFeed = $this->analyzeWetFeedStatus($today);
        $feedAndInventory = $this->analyzeFeedAndInventory($capacity['breakdown'], $today);
        $tasks = $this->analyzeTasks($today);
        $shifts = $this->analyzeShifts($today);

        return [
            'date' => $today->toDateString(),
            'jalali_date' => JalaliHelper::toJalaliDate($today),
            'jalali_full_date' => JalaliHelper::toJalaliFullDate($today),
            'shifts' => $shifts,
            'capacity' => $capacity,
            'breeder_fleet' => $breederFleet,
            'pupation_pipeline' => $pupationPipeline,
            'batch_actions' => $batchActions,
            'climate' => $climate,
            'wet_feed' => $wetFeed,
            'feed_and_inventory' => $feedAndInventory,
            'tasks' => $tasks,
        ];
    }

    private function analyzeWetFeedStatus(Carbon $today): array
    {
        $lastWetFeed = DailyReport::query()
            ->whereDate('report_date', '<=', $today->toDateString())
            ->where(function ($q) {
                $q->where('carrot_kg', '>', 0)
                    ->orWhere('carrot_pulp_kg', '>', 0);
            })
            ->orderByDesc('report_date')
            ->first();

        if (! $lastWetFeed) {
            return [
                'last_date_jalali' => null,
                'days_since_last' => null,
                'status' => 'no_data',
                'is_due' => true,
                'message' => 'هنوز خوراک‌دهی تر (هویج/تفاله) در #گزارش ثبت نشده است؛ امروز وضعیت خوراک تر سالن بررسی و ثبت شود.',
            ];
        }

        $daysSince = max(0, (int) $lastWetFeed->report_date->copy()->startOfDay()->diffInDays($today, false));
        $lastJalali = JalaliHelper::toJalaliDate($lastWetFeed->report_date);

        if ($daysSince === 0) {
            return [
                'last_date_jalali' => $lastJalali,
                'days_since_last' => 0,
                'status' => 'fed_today',
                'is_due' => false,
                'message' => 'خوراک تر امروز ثبت شده است ✅',
            ];
        }

        if ($daysSince === 1) {
            return [
                'last_date_jalali' => $lastJalali,
                'days_since_last' => 1,
                'status' => 'ok_tomorrow',
                'is_due' => false,
                'message' => "آخرین خوراک تر دیروز ({$lastJalali}) داده شده — نوبت بعدی: فردا.",
            ];
        }

        if ($daysSince === 2) {
            return [
                'last_date_jalali' => $lastJalali,
                'days_since_last' => 2,
                'status' => 'due_today',
                'is_due' => true,
                'message' => "امروز نوبت خوراک‌دهی تر کل سالن (~۲ بشکه تفاله / ۵۰ کیلو) است (آخرین بار: {$lastJalali}).",
            ];
        }

        return [
            'last_date_jalali' => $lastJalali,
            'days_since_last' => $daysSince,
            'status' => 'overdue_critical',
            'is_due' => true,
            'message' => '🚨 هشدار قرمز تغذیه: ' . JalaliHelper::toPersianDigits($daysSince)
                . " روز است خوراک تر ثبت نشده (آخرین بار: {$lastJalali})! خطر شدید کم‌آبی و هم‌خواری لاروها.",
        ];
    }

    private function analyzeShifts(Carbon $today): array
    {
        $shifts = WorkShift::with('user')
            ->forDate($today)
            ->get();

        return [
            'has_schedule' => $shifts->isNotEmpty(),
            'items' => $shifts->map(fn (WorkShift $shift) => [
                'user_id' => $shift->user_id,
                'name' => $shift->user?->respectfulName() ?? 'نامشخص',
                'planned_hours' => (float) $shift->planned_hours,
                'shift_type' => $shift->shift_type,
                'shift_type_label' => WorkShift::typeLabels()[$shift->shift_type] ?? $shift->shift_type,
                'is_primary' => $shift->is_primary,
                'notes' => $shift->notes,
            ])->values()->all(),
        ];
    }

    private function analyzeCapacity(Collection $activeBatches, Collection $allTrays): array
    {
        $totalCapacity = (int) config('farm.total_tray_capacity', 1600);

        $eggMicroTrays = (int) $activeBatches->where('stage', Batch::STAGE_EGG_MICRO)->sum('actual_boxes');
        $larvaeTrays = (int) $activeBatches->where('stage', Batch::STAGE_LARVAE)->sum('actual_boxes');
        $pupaTrays = (int) $activeBatches->where('stage', Batch::STAGE_PUPA)->sum('actual_boxes');
        $legacyBeetleTrays = (int) $activeBatches->where('stage', Batch::STAGE_BEETLE)->sum('actual_boxes');
        $breederMeshTrays = $allTrays->whereIn('status', [BreederTray::STATUS_ACTIVE, BreederTray::STATUS_SORTING])->count();

        $usedTrays = $eggMicroTrays + $larvaeTrays + $pupaTrays + $legacyBeetleTrays + $breederMeshTrays;
        $freeTrays = max(0, $totalCapacity - $usedTrays);
        $utilizationPct = $totalCapacity > 0 ? round(($usedTrays / $totalCapacity) * 100, 1) : 0.0;

        return [
            'total_capacity' => $totalCapacity,
            'used_trays' => $usedTrays,
            'free_trays' => $freeTrays,
            'utilization_pct' => $utilizationPct,
            'breakdown' => [
                'egg_micro' => $eggMicroTrays,
                'larvae' => $larvaeTrays,
                'pupa' => $pupaTrays,
                'beetle' => $breederMeshTrays + $legacyBeetleTrays,
            ],
        ];
    }

    private function analyzeBreederFleet(Collection $allTrays, Carbon $today): array
    {
        $targetBoxes = (int) config('farm.breeding.target_breeder_boxes', 50);
        $sortCycle = (int) config('farm.breeding.breeder_sort_after_cycle', 8);
        $retireCycle = (int) config('farm.breeding.breeder_retire_after_cycle', 11);
        $lateGrams = (int) config('farm.breeding.breeder_box_grams_late', 400);

        $inUse = $allTrays->whereIn('status', [BreederTray::STATUS_ACTIVE, BreederTray::STATUS_SORTING]);
        $empty = $allTrays->where('status', BreederTray::STATUS_EMPTY);

        $dueToday = $inUse->filter(function (BreederTray $tray) use ($today, $retireCycle) {
            return $tray->egg_harvest_count < $retireCycle
                && $tray->next_egg_harvest_at !== null
                && $tray->next_egg_harvest_at->copy()->startOfDay()->lte($today);
        });

        $overdue = $dueToday->filter(fn (BreederTray $tray) => $tray->next_egg_harvest_at->copy()->startOfDay()->lt($today));

        $needsSorting = $inUse->filter(function (BreederTray $tray) use ($sortCycle, $lateGrams) {
            return $tray->status === BreederTray::STATUS_SORTING
                || ($tray->egg_harvest_count === $sortCycle && $tray->grams_per_tray < $lateGrams);
        });

        $needsRetirement = $inUse->filter(fn (BreederTray $tray) => $tray->egg_harvest_count >= $retireCycle);

        $standard300Count = $inUse->where('grams_per_tray', '<', $lateGrams)->count();
        $late400Count = $inUse->where('grams_per_tray', '>=', $lateGrams)->count();

        $emptyNumbers = $empty->pluck('tray_number')->values()->all();
        $dueNumbers = $dueToday->pluck('tray_number')->values()->all();
        $overdueNumbers = $overdue->pluck('tray_number')->values()->all();
        $sortNumbers = $needsSorting->pluck('tray_number')->values()->all();
        $retireNumbers = $needsRetirement->pluck('tray_number')->values()->all();

        return [
            'target_boxes' => $targetBoxes,
            'active_boxes' => $inUse->count(),
            'empty_boxes' => $empty->count(),
            'standard_300g_count' => $standard300Count,
            'late_400g_count' => $late400Count,
            'empty_tray_numbers' => $emptyNumbers,
            'formatted_empty_trays' => BreederTray::formatTrayNumbers($emptyNumbers),
            'due_harvest_count' => count($dueNumbers),
            'due_tray_numbers' => $dueNumbers,
            'formatted_due_trays' => BreederTray::formatTrayNumbers($dueNumbers),
            'overdue_harvest_count' => count($overdueNumbers),
            'formatted_overdue_trays' => BreederTray::formatTrayNumbers($overdueNumbers),
            'needs_sorting_count' => count($sortNumbers),
            'formatted_sorting_trays' => BreederTray::formatTrayNumbers($sortNumbers),
            'needs_retirement_count' => count($retireNumbers),
            'formatted_retirement_trays' => BreederTray::formatTrayNumbers($retireNumbers),
        ];
    }

    private function analyzePupationPipeline(Collection $activeBatches, Collection $allTrays, Carbon $today): array
    {
        $lookaheadDays = (int) config('farm.breeding.pupation_pipeline_lookahead_days', 21);
        $intervalDays = (int) config('farm.breeding.egg_harvest_interval_days', 5);
        $sortCycle = (int) config('farm.breeding.breeder_sort_after_cycle', 8);
        $retireCycle = (int) config('farm.breeding.breeder_retire_after_cycle', 11);
        $gramsPerTray = (int) config('farm.breeding.pupa_grams_per_breeder_tray', 350);
        $retentionRate = (float) config('farm.breeding.cycle8_box_retention_rate', 0.75);
        $candidateMinDays = (int) config('farm.breeding.larvae_pupation_candidate_days', 75);

        $cyclesInLookahead = (int) floor($lookaheadDays / max(1, $intervalDays));

        $inUse = $allTrays->whereIn('status', [BreederTray::STATUS_ACTIVE, BreederTray::STATUS_SORTING]);
        $emptyNow = $allTrays->where('status', BreederTray::STATUS_EMPTY)->count();

        $retiringWithinWindow = $inUse->filter(
            fn (BreederTray $t) => $t->egg_harvest_count >= ($retireCycle - $cyclesInLookahead)
        )->count();

        $sortingWithinWindow = $inUse->filter(
            fn (BreederTray $t) => $t->egg_harvest_count >= ($sortCycle - $cyclesInLookahead)
                && $t->egg_harvest_count < $sortCycle
        )->count();

        $expectedCycle8Shrinkage = (int) round($sortingWithinWindow * (1 - $retentionRate));
        $totalTraysNeeded = $emptyNow + $retiringWithinWindow + $expectedCycle8Shrinkage;

        $activePupae = $activeBatches->where('stage', Batch::STAGE_PUPA);
        $activePupaGrams = (int) $activePupae->sum(function (Batch $batch) use ($gramsPerTray) {
            return $batch->pupa_weight_grams ?: ($batch->actual_boxes * $gramsPerTray);
        });

        $pipelineSupplyTrays = $gramsPerTray > 0 ? (int) floor($activePupaGrams / $gramsPerTray) : 0;
        $netDeficitTrays = max(0, $totalTraysNeeded - $pipelineSupplyTrays);
        $neededPupaGrams = $netDeficitTrays * $gramsPerTray;

        $candidates = $activeBatches
            ->where('stage', Batch::STAGE_LARVAE)
            ->map(fn (Batch $batch) => [
                'batch_number' => $batch->batch_number,
                'age_days' => $batch->daysSinceEggDate($today),
                'boxes' => $batch->actual_boxes,
            ])
            ->filter(fn (array $item) => $item['age_days'] >= $candidateMinDays)
            ->sortByDesc('age_days')
            ->values()
            ->take(5)
            ->all();

        $recentPupations = Batch::query()
            ->where('stage', Batch::STAGE_PUPA)
            ->whereDate('created_at', '>=', $today->copy()->subDays(30)->toDateString())
            ->get();

        return [
            'lookahead_days' => $lookaheadDays,
            'empty_now' => $emptyNow,
            'retiring_within_window' => $retiringWithinWindow,
            'expected_cycle8_shrinkage' => $expectedCycle8Shrinkage,
            'total_trays_needed' => $totalTraysNeeded,
            'active_pupa_batches_count' => $activePupae->count(),
            'active_pupa_grams' => $activePupaGrams,
            'pipeline_supply_trays' => $pipelineSupplyTrays,
            'net_deficit_trays' => $netDeficitTrays,
            'needed_pupa_grams' => $neededPupaGrams,
            'needed_pupa_kg' => round($neededPupaGrams / 1000, 2),
            'candidate_larvae_batches' => $candidates,
            'recent_30d_quality' => [
                'total_batches' => $recentPupations->count(),
                'total_grams' => (int) $recentPupations->sum('pupa_weight_grams'),
                'high' => $recentPupations->where('pupa_quality', Batch::PUPA_QUALITY_HIGH)->count(),
                'medium' => $recentPupations->where('pupa_quality', Batch::PUPA_QUALITY_MEDIUM)->count(),
                'low' => $recentPupations->where('pupa_quality', Batch::PUPA_QUALITY_LOW)->count(),
            ],
        ];
    }

    private function analyzeBatchActions(Collection $activeBatches, Carbon $today): array
    {
        $splitMin = (int) config('farm.breeding.first_sift_split_min_days', 45);
        $splitMax = (int) config('farm.breeding.first_sift_split_max_days', 65);
        $harvestMin = (int) config('farm.breeding.harvest_sizing_min_days', 80);
        $stalledDays = (int) config('farm.breeding.stalled_warning_days', 100);
        $pupaEmergenceDays = (int) config('farm.breeding.pupa_emergence_days', 7);
        $pupaOverdueDays = (int) config('farm.breeding.pupa_overdue_days', 14);
        $beetleCullDays = (int) config('farm.breeding.beetle_cull_warning_days', 70);

        $actions = [
            'first_sift_split_window' => [],
            'first_sift_split_overdue' => [],
            'sizing_harvest_ready' => [],
            'stalled_over_100d' => [],
            'pupa_emergence_ready' => [],
            'pupa_overdue' => [],
            'legacy_beetle_cull_warning' => [],
        ];

        foreach ($activeBatches as $batch) {
            $stageDays = $batch->daysInCurrentStage($today);
            $totalDays = $batch->daysSinceEggDate($today);
            $summary = [
                'batch_number' => $batch->batch_number,
                'days' => $totalDays,
                'stage_days' => $stageDays,
                'boxes' => $batch->actual_boxes,
            ];

            if ($batch->stage === Batch::STAGE_EGG_MICRO) {
                if ($totalDays > $stalledDays) {
                    $actions['stalled_over_100d'][] = $summary;
                } elseif ($totalDays > $splitMax) {
                    $actions['first_sift_split_overdue'][] = $summary;
                } elseif ($totalDays >= $splitMin) {
                    $actions['first_sift_split_window'][] = $summary;
                }
            } elseif ($batch->stage === Batch::STAGE_LARVAE) {
                if ($totalDays > $stalledDays) {
                    $actions['stalled_over_100d'][] = $summary;
                } elseif ($totalDays >= $harvestMin) {
                    $actions['sizing_harvest_ready'][] = $summary;
                }
            } elseif ($batch->stage === Batch::STAGE_PUPA) {
                if ($stageDays >= $pupaOverdueDays) {
                    $actions['pupa_overdue'][] = $summary;
                } elseif ($stageDays >= $pupaEmergenceDays) {
                    $actions['pupa_emergence_ready'][] = $summary;
                }
            } elseif ($batch->stage === Batch::STAGE_BEETLE && $stageDays >= $beetleCullDays) {
                $actions['legacy_beetle_cull_warning'][] = $summary;
            }
        }

        return $actions;
    }

    private function analyzeClimate(Carbon $today): array
    {
        $rollingDays = (int) config('farm.climate.rolling_days', 3);
        $tempMin = (float) config('farm.climate.temp_min', 25.0);
        $tempMax = (float) config('farm.climate.temp_max', 28.0);
        $humMin = (float) config('farm.climate.humidity_min', 55.0);
        $humMax = (float) config('farm.climate.humidity_max', 65.0);

        $fromDate = $today->copy()->subDays(max(0, $rollingDays - 1))->toDateString();

        $reports = DailyReport::query()
            ->whereDate('report_date', '>=', $fromDate)
            ->whereDate('report_date', '<=', $today->toDateString())
            ->orderByDesc('report_date')
            ->get();

        $temps = $reports->pluck('temperature')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
        $hums = $reports->pluck('humidity')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);

        $avgTemp = $temps->isNotEmpty() ? round($temps->avg(), 1) : null;
        $avgHumidity = $hums->isNotEmpty() ? round($hums->avg(), 1) : null;

        $tempStatus = 'no_data';
        $humidityStatus = 'no_data';
        $alerts = [];

        if ($avgTemp !== null) {
            if ($avgTemp < $tempMin) {
                $tempStatus = 'cold_slowdown';
                $alerts[] = "میانگین دمای ۳ روزه ({$avgTemp}°C) زیر حد مطلوب ۲۵ درجه است (ریسک افت ۲۵ تا ۳۰ درصدی سرعت رشد لارو).";
            } elseif ($avgTemp > $tempMax) {
                $tempStatus = 'hot_stress';
                $alerts[] = "میانگین دمای ۳ روزه ({$avgTemp}°C) بالاتر از ۲۸ درجه است (خطر استرس گرمایی و خشکی بستر).";
            } else {
                $tempStatus = 'optimal';
            }
        } else {
            $alerts[] = 'در ۳ روز گذشته دمای سالن در #گزارش ثبت نشده است.';
        }

        if ($avgHumidity !== null) {
            if ($avgHumidity < $humMin) {
                $humidityStatus = 'dry';
                $alerts[] = "میانگین رطوبت ۳ روزه ({$avgHumidity}%) پایین‌تر از ۵۵% است (نیاز به رطوبت‌دهی / هویج تازه).";
            } elseif ($avgHumidity > $humMax) {
                $humidityStatus = 'humid_mold_risk';
                $alerts[] = "میانگین رطوبت ۳ روزه ({$avgHumidity}%) بالاتر از ۶۵% است (خطر کپک‌زدگی بستر و رشد کنه).";
            } else {
                $humidityStatus = 'optimal';
            }
        }

        $elevatedMortality = $reports->first(fn (DailyReport $r) => in_array($r->mortality_status, ['elevated', 'critical'], true));
        if ($elevatedMortality) {
            $alerts[] = '🚨 در گزارش‌های ۳ روز اخیر وضعیت تلفات «' . ($elevatedMortality->mortality_status === 'critical' ? 'بحرانی' : 'افزایشی') . '» ثبت شده است!';
        }

        return [
            'rolling_days' => $rollingDays,
            'reports_count' => $reports->count(),
            'avg_temp' => $avgTemp,
            'avg_humidity' => $avgHumidity,
            'temp_status' => $tempStatus,
            'humidity_status' => $humidityStatus,
            'alerts' => $alerts,
        ];
    }

    private function analyzeFeedAndInventory(array $stageBreakdown, Carbon $today): array
    {
        $branRates = config('farm.feed_estimates.bran_kg_per_tray_day');
        $carrotRates = config('farm.feed_estimates.carrot_kg_per_tray_day');
        $pulpRates = config('farm.feed_estimates.carrot_pulp_kg_per_tray_day');

        $estimatedDailyBran = 0.0;
        $estimatedDailyCarrot = 0.0;
        $estimatedDailyPulp = 0.0;

        foreach (['egg_micro', 'larvae', 'beetle', 'pupa'] as $stage) {
            $trayCount = (int) ($stageBreakdown[$stage] ?? 0);
            $estimatedDailyBran += $trayCount * (float) ($branRates[$stage] ?? 0);
            $estimatedDailyCarrot += $trayCount * (float) ($carrotRates[$stage] ?? 0);
            $estimatedDailyPulp += $trayCount * (float) ($pulpRates[$stage] ?? 0);
        }

        $estimatedDailyBran = round($estimatedDailyBran, 2);
        $estimatedDailyCarrot = round($estimatedDailyCarrot, 2);
        $estimatedDailyPulp = round($estimatedDailyPulp, 2);

        $lookbackDays = (int) config('farm.inventory.actual_avg_lookback_days', 14);
        $minActualDays = (int) config('farm.inventory.min_actual_days_for_avg', 3);
        $fromDate = $today->copy()->subDays($lookbackDays - 1)->toDateString();

        $branReports = DailyReport::query()
            ->whereDate('report_date', '>=', $fromDate)
            ->whereDate('report_date', '<=', $today->toDateString())
            ->where('bran_kg', '>', 0)
            ->get();

        $actualReportedDays = $branReports->pluck('report_date')->map(fn ($d) => $d->toDateString())->unique()->count();
        $actualDailyBranAvg = $actualReportedDays >= $minActualDays
            ? round((float) $branReports->sum('bran_kg') / $actualReportedDays, 2)
            : null;

        $activeDailyBranRate = $actualDailyBranAvg ?? $estimatedDailyBran;
        $rateSource = $actualDailyBranAvg !== null ? 'actual' : 'estimated';

        $loggedBranStock = round(InventoryMovement::currentStockKg(InventoryMovement::ITEM_BRAN), 2);
        $estimatedUnloggedBran = $this->estimateUnloggedBranSinceBaseline($today, $estimatedDailyBran);
        $effectiveBranStock = round(max(0.0, $loggedBranStock - $estimatedUnloggedBran), 2);

        $runwayDays = $activeDailyBranRate > 0
            ? round($effectiveBranStock / $activeDailyBranRate, 1)
            : null;

        $warningDays = (float) config('farm.inventory.bran_warning_runway_days', 10);
        $branAlert = 'ok';
        if ($effectiveBranStock <= 0) {
            $branAlert = 'critical_empty';
        } elseif ($runwayDays !== null && $runwayDays < $warningDays) {
            $branAlert = 'warning_under_threshold';
        }

        return [
            'logged_bran_stock_kg' => $loggedBranStock,
            'estimated_unlogged_bran_kg' => $estimatedUnloggedBran,
            'effective_bran_stock_kg' => $effectiveBranStock,
            'actual_daily_bran_avg_kg' => $actualDailyBranAvg,
            'estimated_daily_bran_kg' => $estimatedDailyBran,
            'active_daily_bran_rate_kg' => $activeDailyBranRate,
            'rate_source' => $rateSource,
            'bran_runway_days' => $runwayDays,
            'bran_warning_days' => $warningDays,
            'bran_alert' => $branAlert,
            'estimated_daily_carrot_kg' => $estimatedDailyCarrot,
            'estimated_daily_carrot_pulp_kg' => $estimatedDailyPulp,
            'estimated_weekly_bran_kg' => round($activeDailyBranRate * 7, 1),
            'estimated_weekly_carrot_kg' => round($estimatedDailyCarrot * 7, 1),
            'estimated_weekly_carrot_pulp_kg' => round($estimatedDailyPulp * 7, 1),
        ];
    }

    private function estimateUnloggedBranSinceBaseline(Carbon $today, float $estimatedDailyBran): float
    {
        if ($estimatedDailyBran <= 0) {
            return 0.0;
        }

        $latestAdjustment = InventoryMovement::query()
            ->where('item', InventoryMovement::ITEM_BRAN)
            ->where('movement_type', InventoryMovement::TYPE_ADJUSTMENT)
            ->latest('movement_date')
            ->latest('id')
            ->first();

        if ($latestAdjustment) {
            $checkStart = $latestAdjustment->movement_date->copy()->addDay()->startOfDay();
        } else {
            $firstMovement = InventoryMovement::query()
                ->where('item', InventoryMovement::ITEM_BRAN)
                ->orderBy('movement_date')
                ->first();

            if (! $firstMovement) {
                return 0.0;
            }

            $checkStart = $firstMovement->movement_date->copy()->startOfDay();
        }

        $yesterday = $today->copy()->subDay()->startOfDay();

        if ($checkStart->gt($yesterday)) {
            return 0.0;
        }

        $totalDaysToCheck = (int) $checkStart->diffInDays($yesterday) + 1;

        $loggedReportDays = DailyReport::query()
            ->whereDate('report_date', '>=', $checkStart->toDateString())
            ->whereDate('report_date', '<=', $yesterday->toDateString())
            ->where('bran_kg', '>', 0)
            ->pluck('report_date')
            ->map(fn ($d) => $d->toDateString())
            ->unique()
            ->count();

        $unloggedDays = max(0, $totalDaysToCheck - $loggedReportDays);

        return round($unloggedDays * $estimatedDailyBran, 2);
    }

    private function analyzeTasks(Carbon $today): array
    {
        $openTasks = Task::with('assignee')
            ->open()
            ->orderBy('deadline')
            ->orderBy('id')
            ->get();

        $overdue = $openTasks->filter(
            fn (Task $t) => $t->deadline !== null && $t->deadline->copy()->startOfDay()->lt($today)
        );

        $byAssignee = $openTasks
            ->groupBy(fn (Task $t) => $t->assignee?->respectfulName() ?? $t->assignee_name ?? 'تعیین‌نشده')
            ->map(fn (Collection $group) => $group->map(fn (Task $t) => [
                'code' => $t->code,
                'type' => Task::typeLabels()[$t->task_type] ?? $t->task_type,
                'description' => $t->description,
                'deadline' => $t->deadline ? JalaliHelper::toJalaliDate($t->deadline) : null,
                'is_overdue' => $t->deadline !== null && $t->deadline->copy()->startOfDay()->lt($today),
            ])->values()->all())
            ->all();

        return [
            'open_count' => $openTasks->count(),
            'overdue_count' => $overdue->count(),
            'by_assignee' => $byAssignee,
        ];
    }
}
