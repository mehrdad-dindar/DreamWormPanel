<x-filament-panels::page>
    @php
        $data = $this->getAnalysis();
        $uc = $data['unit_costs'];
        $exp = $data['expenses'];
        $prod = $data['production'];
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="flex gap-2">
            @foreach ([30 => '۳۰ روز اخیر', 90 => '۹۰ روز اخیر (یک چرخه کامل)', 180 => '۶ ماه اخیر'] as $d => $label)
                <x-filament::button
                    size="sm"
                    :color="$this->days === $d ? 'primary' : 'gray'"
                    wire:click="setDays({{ $d }})"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        <div class="text-sm text-gray-500 dark:text-gray-400">
            بازه: <strong>{{ $data['period']['start_jalali'] }}</strong> تا <strong>{{ $data['period']['end_jalali'] }}</strong>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="text-xs text-gray-500 dark:text-gray-400">بهای تمام‌شده خالص هر کیلو لارو زنده</div>
            <div class="mt-2 text-xl font-bold text-primary-600 dark:text-primary-400">
                {{ $uc['net_per_kg'] !== null ? \App\Support\JalaliHelper::formatToman($uc['net_per_kg']) : 'بدون برداشت ثبت‌شده' }}
            </div>
            <div class="mt-1 text-xs text-gray-500">پس از کسر درآمد فروش فراس</div>
        </div>

        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="text-xs text-gray-500 dark:text-gray-400">بهای تمام‌شده ناخالص لارو زنده</div>
            <div class="mt-2 text-xl font-bold">
                {{ $uc['gross_per_kg'] !== null ? \App\Support\JalaliHelper::formatToman($uc['gross_per_kg']) : '—' }}
            </div>
            <div class="mt-1 text-xs text-gray-500">کل هزینه تولید ÷ برداشت دوره</div>
        </div>

        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="text-xs text-gray-500 dark:text-gray-400">معادل تخمینی لارو خشک (ضریب ۲.۶)</div>
            <div class="mt-2 text-xl font-bold text-warning-600 dark:text-warning-400">
                {{ $uc['dried_est_per_kg'] !== null ? \App\Support\JalaliHelper::formatToman($uc['dried_est_per_kg']) : '—' }}
            </div>
            <div class="mt-1 text-xs text-gray-500">برآورد هزینه ماده اولیه بدون انرژی خشک‌کن</div>
        </div>

        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="text-xs text-gray-500 dark:text-gray-400">میانگین قیمت خرید هر کیلو سبوس (۹۰ روز)</div>
            <div class="mt-2 text-xl font-bold text-info-600 dark:text-info-400">
                {{ $uc['avg_bran_price_per_kg'] !== null ? \App\Support\JalaliHelper::formatToman($uc['avg_bran_price_per_kg']) : 'نیاز به ثبت ورود سبوس' }}
            </div>
            <div class="mt-1 text-xs text-gray-500">FCR دوره: {{ $prod['fcr'] ?? '—' }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <h3 class="font-bold text-base mb-4">ریز هزینه‌های مستقیم و سربار تولید در دوره</h3>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt>خرید سبوس</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::formatToman($exp['bran']) }}</dd></div>
                <div class="flex justify-between"><dt>خرید هویج / خوراک تر</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::formatToman($exp['wet_feed']) }}</dd></div>
                <div class="flex justify-between"><dt>حقوق و دستمزد</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::formatToman($exp['labor']) }}</dd></div>
                <div class="flex justify-between"><dt>قبوض و انرژی</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::formatToman($exp['energy']) }}</dd></div>
                <div class="flex justify-between"><dt>سوخت و بنزین</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::formatToman($exp['logistics']) }}</dd></div>
                <div class="flex justify-between"><dt>بسته‌بندی و ملزومات</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::formatToman($exp['packaging']) }}</dd></div>
                <div class="flex justify-between"><dt>سایر هزینه‌های تولید</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::formatToman($exp['other']) }}</dd></div>
                <div class="flex justify-between pt-2 border-t dark:border-white/10 text-success-600"><dt>کسر درآمد فرعی فروش فراس</dt><dd class="font-semibold">- {{ \App\Support\JalaliHelper::formatToman($exp['frass_credit']) }}</dd></div>
                <div class="flex justify-between pt-2 border-t dark:border-white/10 font-bold text-base"><dt>خالص هزینه تولید دوره</dt><dd>{{ \App\Support\JalaliHelper::formatToman($exp['net_cost']) }}</dd></div>
            </dl>
        </div>

        <div class="bg-white dark:bg-gray-900 rounded-xl p-5 ring-1 ring-gray-950/5 dark:ring-white/10">
            <h3 class="font-bold text-base mb-4">عملکرد برداشت دوره</h3>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt>لارو برداشت‌شده</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::toPersianDigits($prod['larvae_kg']) }} کیلوگرم</dd></div>
                <div class="flex justify-between"><dt>فراس (کود) برداشت‌شده</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::toPersianDigits($prod['frass_kg']) }} کیلوگرم</dd></div>
                <div class="flex justify-between"><dt>سبوس مصرفی ثبت‌شده</dt><dd class="font-semibold">{{ \App\Support\JalaliHelper::toPersianDigits($prod['bran_consumed_kg']) }} کیلوگرم</dd></div>
                <div class="flex justify-between"><dt>ضریب تبدیل خوراک (FCR - هدف ۱.۸ تا ۲.۲)</dt><dd class="font-semibold">{{ $prod['fcr'] !== null ? \App\Support\JalaliHelper::toPersianDigits($prod['fcr']) : '—' }}</dd></div>
            </dl>
            <p class="mt-4 text-xs text-gray-500 leading-relaxed">
                نکته: خریدهای مربوط به بازرگانی «سوپرورم» عمداً از فرمول قیمت تمام‌شده تولید میل‌ورم جدا شده‌اند تا بهای تمام‌شده هر کیلو لارو میل‌ورم ۱۰۰٪ دقیق بماند.
            </p>
        </div>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10 overflow-x-auto">
        <div class="p-4 border-b dark:border-white/10 font-bold">بهای تمام‌شده تحلیلی به تفکیک آخرین بچ‌های برداشت‌شده</div>
        <table class="w-full text-sm text-right divide-y divide-gray-200 dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5 text-gray-600 dark:text-gray-300">
            <tr>
                <th class="px-4 py-3">شماره بچ</th>
                <th class="px-4 py-3">تعداد سینی</th>
                <th class="px-4 py-3">طول دوره</th>
                <th class="px-4 py-3">برداشت لارو</th>
                <th class="px-4 py-3">سبوس تخمینی</th>
                <th class="px-4 py-3">سربار سالن</th>
                <th class="px-4 py-3">بهای تمام‌شده هر کیلو</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse ($data['batches'] as $b)
                <tr>
                    <td class="px-4 py-3 font-bold">#{{ $b['batch_number'] }}</td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::toPersianDigits($b['boxes']) }}</td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::toPersianDigits($b['cycle_days']) }} روز</td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::toPersianDigits($b['harvested_larvae_kg']) }} کیلو</td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($b['est_bran_cost']) }}</td>
                    <td class="px-4 py-3">{{ \App\Support\JalaliHelper::formatToman($b['est_overhead_cost']) }}</td>
                    <td class="px-4 py-3 font-bold text-primary-600 dark:text-primary-400">
                        {{ $b['est_cost_per_kg'] !== null ? \App\Support\JalaliHelper::formatToman($b['est_cost_per_kg']) : '—' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-gray-500">هنوز بچی با وزن لارو برداشت‌شده ثبت نشده است.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
