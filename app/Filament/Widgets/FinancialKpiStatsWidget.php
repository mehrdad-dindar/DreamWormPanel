<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use App\Support\JalaliHelper;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FinancialKpiStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;
    protected ?string $heading = 'شاخص‌های مالی ماه جاری (تفکیک‌شده از سرمایه شرکا)';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole([
            'super_admin',
            \App\Models\User::ROLE_SUPERVISOR,
            \App\Models\User::ROLE_SALES,
            \App\Models\User::ROLE_PARTNER,
        ]) ?? false;
    }
    protected function getStats(): array
    {
        $startOfMonth = verta()->startMonth()->toCarbon()->toDateString();

        $income = (int) Transaction::operationalIncome()
            ->whereDate('transaction_date', '>=', $startOfMonth)
            ->sum('amount');

        $expense = (int) Transaction::operationalExpense()
            ->whereDate('transaction_date', '>=', $startOfMonth)
            ->sum('amount');

        $netProfit = $income - $expense;
        $marginPct = $income > 0 ? round(($netProfit / $income) * 100, 1) : 0;

        $capitalIn = (int) Transaction::capitalInjection()
            ->whereDate('transaction_date', '>=', $startOfMonth)
            ->sum('amount');

        $partnerOut = (int) Transaction::partnerWithdrawal()
            ->whereDate('transaction_date', '>=', $startOfMonth)
            ->sum('amount');

        return [
            Stat::make('درآمد عملیاتی ماه', JalaliHelper::formatToman($income))
                ->description('فقط فروش و درآمد واقعی')
                ->color('success'),

            Stat::make('هزینه عملیاتی ماه', JalaliHelper::formatToman($expense))
                ->description('خرید سبوس، هویج، انرژی، دستمزد...')
                ->color('danger'),

            Stat::make('سود / زیان خالص عملیاتی', JalaliHelper::formatToman($netProfit))
                ->description('حاشیه سود: ' . JalaliHelper::toPersianDigits($marginPct) . '%')
                ->color($netProfit >= 0 ? 'success' : 'danger'),

            Stat::make('آورده و برداشت شرکا', JalaliHelper::formatToman($capitalIn))
                ->description('برداشت شرکا: ' . JalaliHelper::formatToman($partnerOut))
                ->color('info'),
        ];
    }
}
