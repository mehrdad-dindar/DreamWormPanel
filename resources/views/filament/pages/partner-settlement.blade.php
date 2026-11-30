<x-filament-panels::page>
    @php
        $report = $this->getReportData();
        $pnl = $report['farm_pnl'];
        $totals = $report['totals'];
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="flex flex-wrap gap-2">
            @foreach ([
                'current_month' => 'ماه جاری شمسی',
                'last_30_days' => '۳۰ روز اخیر',
                'last_90_days' => '۹۰ روز اخیر',
                'all_time' => 'کل دوره',
            ] as $key => $label)
                <x-filament::button
                    size="sm"
                    :color="$this->period === $key ? 'primary' : 'gray'"
                    wire:click="setPeriod('{{ $key }}')"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        <div class="text-sm text-gray-500 dark:text-gray-400">
            بازه محاسبه: <strong>{{ $report['period']['start_jalali'] }}</strong> تا <strong>{{ $report['period']['end_jalali'] }}</strong>
            ({{ \App\Support\JalaliHelper::toPersianDigits($report['period']['days']) }} روز)
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="text-xs text-gray-500 dark:text-gray-400">درآمد عملیاتی دوره</div>
            <div class="mt-2 text-xl font-bold text-success-600 dark:text-success-400">
                {{ \App\Support\JalaliHelper::formatToman($pnl['operational_income']) }}
            </div>
        </div>
        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="text-xs text-gray-500 dark:text-gray-400">هزینه عملیاتی دوره</div>
            <div class="mt-2 text-xl font-bold text-danger-600 dark:text-danger-400">
                {{ \App\Support\JalaliHelper::formatToman($pnl['operational_expense']) }}
            </div>
        </div>
        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="text-xs text-gray-500 dark:text-gray-400">سود / زیان خالص قابل تقسیم</div>
            <div class="mt-2 text-xl font-bold {{ $pnl['operational_net_profit'] >= 0 ? 'text-primary-600 dark:text-primary-400' : 'text-danger-600' }}">
                {{ ($pnl['operational_net_profit'] < 0 ? '-' : '') . \App\Support\JalaliHelper::formatToman(abs($pnl['operational_net_profit'])) }}
            </div>
        </div>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10 overflow-x-auto">
        <table class="w-full text-sm text-right divide-y divide-gray-200 dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5 text-gray-600 dark:text-gray-300">
            <tr>
                <th class="px-4 py-3 font-semibold">شریک</th>
                <th class="px-4 py-3 font-semibold">سهم شراکت</th>
                <th class="px-4 py-3 font-semibold">ساعات کارکرد</th>
                <th class="px-4 py-3 font-semibold">دستمزد استحقاقی (ساعت + مسئولیت)</th>
                <th class="px-4 py-3 font-semibold">دستمزد پرداخت‌شده</th>
                <th class="px-4 py-3 font-semibold">آورده سرمایه</th>
                <th class="px-4 py-3 font-semibold">برداشت شریک</th>
                <th class="px-4 py-3 font-semibold">سهم سود دوره</th>
                <th class="px-4 py-3 font-semibold">مانده تسویه نهایی</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($report['partners'] as $partner)
                <tr>
                    <td class="px-4 py-3 font-bold">
                        {{ $partner['name'] }}
                        @if ($partner['notes'])
                            <div class="text-xs font-normal text-gray-500">{{ $partner['notes'] }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::toPersianDigits($partner['share_pct']) }}%</td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::toPersianDigits($partner['hours']) }} ساعت</td>
                    <td class="px-4 py-3">
                        {{ \App\Support\JalaliHelper::formatToman($partner['earned_wage']) }}
                        <div class="text-xs text-gray-500">
                            ساعتی: {{ \App\Support\JalaliHelper::formatToman($partner['hourly_wage']) }} | مسئولیت: {{ \App\Support\JalaliHelper::formatToman($partner['allowance_pro_rated']) }}
                        </div>
                    </td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($partner['paid_wage']) }}</td>
                    <td class="px-4 py-3 text-info-600 dark:text-info-400">{{ \App\Support\JalaliHelper::formatToman($partner['capital_injected']) }}</td>
                    <td class="px-4 py-3 text-warning-600 dark:text-warning-400">{{ \App\Support\JalaliHelper::formatToman($partner['withdrawn']) }}</td>
                    <td class="px-4 py-3">{{ ($partner['profit_share'] < 0 ? '-' : '') . \App\Support\JalaliHelper::formatToman(abs($partner['profit_share'])) }}</td>
                    <td class="px-4 py-3 font-bold {{ $partner['net_balance'] >= 0 ? 'text-success-600 dark:text-success-400' : 'text-danger-600 dark:text-danger-400' }}">
                        {{ ($partner['net_balance'] < 0 ? '-' : '+') . \App\Support\JalaliHelper::formatToman(abs($partner['net_balance'])) }}
                        <div class="text-xs font-normal text-gray-500">
                            {{ $partner['net_balance'] >= 0 ? 'طلب از مجموعه' : 'بدهکار به صندوق' }}
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
            <tfoot class="bg-gray-50 dark:bg-white/5 font-bold">
            <tr>
                <td class="px-4 py-3">جمع کل</td>
                <td class="px-4 py-3">۱۰۰%</td>
                <td class="px-4 py-3">{{ \App\Support\JalaliHelper::toPersianDigits($totals['hours']) }} ساعت</td>
                <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($totals['earned_wage']) }}</td>
                <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($totals['paid_wage']) }}</td>
                <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($totals['capital_injected']) }}</td>
                <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($totals['withdrawn']) }}</td>
                <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($totals['profit_share']) }}</td>
                <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($totals['net_balance']) }}</td>
            </tr>
            </tfoot>
        </table>
    </div>
</x-filament-panels::page>
