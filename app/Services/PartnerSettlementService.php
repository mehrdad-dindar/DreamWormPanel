<?php

namespace App\Services;

use App\Models\PartnerProfile;
use App\Models\Transaction;
use App\Models\WorkSession;
use App\Support\JalaliHelper;
use Carbon\Carbon;

class PartnerSettlementService
{
    public function calculate(Carbon $startDate, Carbon $endDate): array
    {
        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();
        $startDt = $startDate->copy()->startOfDay();
        $endDt = $endDate->copy()->endOfDay();

        // Period Operational P&L (strictly excluding capital_injection & partner_withdrawal)
        $txBase = Transaction::query()
            ->whereDate('transaction_date', '>=', $startStr)
            ->whereDate('transaction_date', '<=', $endStr);

        $operationalIncome = (int) (clone $txBase)->operationalIncome()->sum('amount');
        $operationalExpense = (int) (clone $txBase)->operationalExpense()->sum('amount');
        $operationalNetProfit = $operationalIncome - $operationalExpense;

        $profiles = PartnerProfile::with('user')
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        // Pro-rate monthly management allowance if window is shorter/longer than ~30 days
        $daysInPeriod = max(1, (int) $startDate->copy()->startOfDay()->diffInDays($endDate->copy()->startOfDay()) + 1);
        $allowanceMultiplier = round($daysInPeriod / 30, 4);

        $partners = [];
        $totals = [
            'hours' => 0.0,
            'earned_wage' => 0,
            'paid_wage' => 0,
            'capital_injected' => 0,
            'withdrawn' => 0,
            'profit_share' => 0,
            'net_balance' => 0,
        ];

        foreach ($profiles as $profile) {
            $user = $profile->user;
            if (! $user) {
                continue;
            }

            $sessions = WorkSession::query()
                ->where('user_id', $user->id)
                ->whereBetween('start_time', [$startDt, $endDt])
                ->whereNotNull('end_time')
                ->get();

            $totalMinutes = $sessions->sum(
                fn (WorkSession $s) => abs(Carbon::parse($s->start_time)->diffInMinutes(Carbon::parse($s->end_time)))
            );
            $hours = round($totalMinutes / 60, 1);

            $hourlyWage = (int) round($hours * $profile->hourly_rate_toman);
            $managementAllowance = (int) round($profile->management_allowance_toman * $allowanceMultiplier);
            $earnedWage = $hourlyWage + $managementAllowance;

            $paidWage = (int) Transaction::query()
                ->where('user_id', $user->id)
                ->operationalExpense()
                ->where('category', 'حقوق و دستمزد')
                ->whereDate('transaction_date', '>=', $startStr)
                ->whereDate('transaction_date', '<=', $endStr)
                ->sum('amount');

            $capitalInjected = (int) Transaction::query()
                ->where('user_id', $user->id)
                ->capitalInjection()
                ->whereDate('transaction_date', '>=', $startStr)
                ->whereDate('transaction_date', '<=', $endStr)
                ->sum('amount');

            $withdrawn = (int) Transaction::query()
                ->where('user_id', $user->id)
                ->partnerWithdrawal()
                ->whereDate('transaction_date', '>=', $startStr)
                ->whereDate('transaction_date', '<=', $endStr)
                ->sum('amount');

            $sharePct = (float) $profile->ownership_share_pct;
            $profitShare = (int) round($operationalNetProfit * ($sharePct / 100));

            // Net settlement balance owed TO the partner (+ = farm owes partner, - = partner owes farm)
            $netBalance = ($earnedWage - $paidWage) + ($capitalInjected - $withdrawn) + $profitShare;

            $partners[] = [
                'user_id' => $user->id,
                'name' => $user->respectfulName(),
                'notes' => $profile->notes,
                'share_pct' => $sharePct,
                'hourly_rate' => $profile->hourly_rate_toman,
                'monthly_allowance' => $profile->management_allowance_toman,
                'hours' => $hours,
                'hourly_wage' => $hourlyWage,
                'allowance_pro_rated' => $managementAllowance,
                'earned_wage' => $earnedWage,
                'paid_wage' => $paidWage,
                'unpaid_wage' => $earnedWage - $paidWage,
                'capital_injected' => $capitalInjected,
                'withdrawn' => $withdrawn,
                'net_capital' => $capitalInjected - $withdrawn,
                'profit_share' => $profitShare,
                'net_balance' => $netBalance,
            ];

            $totals['hours'] = round($totals['hours'] + $hours, 1);
            $totals['earned_wage'] += $earnedWage;
            $totals['paid_wage'] += $paidWage;
            $totals['capital_injected'] += $capitalInjected;
            $totals['withdrawn'] += $withdrawn;
            $totals['profit_share'] += $profitShare;
            $totals['net_balance'] += $netBalance;
        }

        return [
            'period' => [
                'start_jalali' => JalaliHelper::toJalaliDate($startDate),
                'end_jalali' => JalaliHelper::toJalaliDate($endDate),
                'days' => $daysInPeriod,
            ],
            'farm_pnl' => [
                'operational_income' => $operationalIncome,
                'operational_expense' => $operationalExpense,
                'operational_net_profit' => $operationalNetProfit,
            ],
            'partners' => $partners,
            'totals' => $totals,
        ];
    }
}
