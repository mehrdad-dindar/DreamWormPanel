<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\DailyReport;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkSession;
use App\Services\BreedingEngineService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Carbon\Carbon;
use Illuminate\Console\Command;

class FarmWeeklyInvestorReportCommand extends Command
{
    protected $signature = 'farm:weekly-investor-report
                            {--dry-run : Print the weekly executive report in terminal without sending to Telegram/Bale}';

    protected $description = 'Aggregate 7-day production & financial KPIs and send Friday 20:00 executive investor report';

    public function handle(
        BreedingEngineService $engine,
        OpenRouterService $ai,
        MessengerService $messenger
    ): int {
        $end = JalaliHelper::today();
        $start = $end->copy()->subDays(6);

        $kpis = $this->aggregateWeeklyKpis($start, $end, $engine);
        $message = $this->buildReportMessage($kpis, $ai);

        if ($this->option('dry-run')) {
            $this->line(strip_tags($message));

            return self::SUCCESS;
        }

        $messenger->broadcastToPartners($message);
        $this->info("Weekly investor report sent for {$kpis['period_label']}.");

        return self::SUCCESS;
    }

    private function aggregateWeeklyKpis(Carbon $start, Carbon $end, BreedingEngineService $engine): array
    {
        $startStr = $start->toDateString();
        $endStr = $end->toDateString();

        // 1. Production Metrics (7 days)
        $reports = DailyReport::query()
            ->whereDate('report_date', '>=', $startStr)
            ->whereDate('report_date', '<=', $endStr)
            ->get();

        $branConsumedKg = round((float) $reports->sum('bran_kg'), 2);
        $carrotKg = round((float) $reports->sum('carrot_kg'), 2);
        $carrotPulpKg = round((float) $reports->sum('carrot_pulp_kg'), 2);
        $larvaeHarvestedKg = round((float) $reports->sum('larvae_harvested_kg'), 2);
        $frassHarvestedKg = round((float) $reports->sum('frass_kg'), 2);

        if ($larvaeHarvestedKg <= 0) {
            $larvaeHarvestedKg = round((float) Batch::query()
                ->where('status', Batch::STATUS_HARVESTED)
                ->whereBetween('updated_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
                ->sum('harvested_larvae_kg'), 2);
        }

        $fcr = ($larvaeHarvestedKg > 0 && $branConsumedKg > 0)
            ? round($branConsumedKg / $larvaeHarvestedKg, 2)
            : null;

        $avgTemp = $reports->whereNotNull('temperature')->avg('temperature');
        $avgHumidity = $reports->whereNotNull('humidity')->avg('humidity');
        $newBatchesCount = Batch::query()
            ->whereDate('egg_date', '>=', $startStr)
            ->whereDate('egg_date', '<=', $endStr)
            ->count();

        // 2. Financial Metrics (Strict separation: capital_injection & partner_withdrawal NEVER inflate P&L)
        $txBase = Transaction::query()
            ->whereDate('transaction_date', '>=', $startStr)
            ->whereDate('transaction_date', '<=', $endStr);

        $operationalIncome = (int) (clone $txBase)->operationalIncome()->sum('amount');
        $operationalExpense = (int) (clone $txBase)->operationalExpense()->sum('amount');
        $netProfit = $operationalIncome - $operationalExpense;
        $profitMarginPct = $operationalIncome > 0
            ? round(($netProfit / $operationalIncome) * 100, 1)
            : null;

        $capitalInjection = (int) (clone $txBase)->capitalInjection()->sum('amount');
        $partnerWithdrawal = (int) (clone $txBase)->partnerWithdrawal()->sum('amount');

        $expenseBreakdown = (clone $txBase)
            ->operationalExpense()
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->limit(4)
            ->pluck('total', 'category')
            ->toArray();

        // 3. Task Execution & Work Hours
        $completedTasks = Task::query()
            ->where('status', Task::STATUS_COMPLETED)
            ->whereBetween('completed_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->count();

        $openTasks = Task::open()->count();
        $taskTotalPool = $completedTasks + $openTasks;
        $taskCompletionRate = $taskTotalPool > 0 ? round(($completedTasks / $taskTotalPool) * 100, 1) : 100.0;

        $sessions = WorkSession::with('user')
            ->whereBetween('start_time', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->whereNotNull('end_time')
            ->get();

        $hoursByMember = $sessions->groupBy('user_id')->map(function ($userSessions) {
            /** @var User|null $u */
            $u = $userSessions->first()?->user;
            $minutes = $userSessions->sum(fn ($s) => abs(Carbon::parse($s->start_time)->diffInMinutes(Carbon::parse($s->end_time))));

            return [
                'name' => $u?->respectfulName() ?? 'همکار',
                'hours' => round($minutes / 60, 1),
            ];
        })->values()->all();

        $engineSnapshot = $engine->analyze($end);

        return [
            'period_label' => JalaliHelper::toJalaliDate($start) . ' تا ' . JalaliHelper::toJalaliDate($end),
            'production' => [
                'reports_count' => $reports->count(),
                'bran_kg' => $branConsumedKg,
                'carrot_kg' => $carrotKg,
                'carrot_pulp_kg' => $carrotPulpKg,
                'larvae_kg' => $larvaeHarvestedKg,
                'frass_kg' => $frassHarvestedKg,
                'fcr' => $fcr,
                'avg_temp' => $avgTemp !== null ? round((float) $avgTemp, 1) : null,
                'avg_humidity' => $avgHumidity !== null ? round((float) $avgHumidity, 1) : null,
                'new_batches_count' => $newBatchesCount,
                'capacity_pct' => $engineSnapshot['capacity']['utilization_pct'],
                'used_trays' => $engineSnapshot['capacity']['used_trays'],
                'total_trays' => $engineSnapshot['capacity']['total_capacity'],
                'active_breeders' => $engineSnapshot['breeder_fleet']['active_boxes'],
                'target_breeders' => $engineSnapshot['breeder_fleet']['target_boxes'],
                'bran_runway_days' => $engineSnapshot['feed_and_inventory']['bran_runway_days'],
                'effective_bran_stock_kg' => $engineSnapshot['feed_and_inventory']['effective_bran_stock_kg'],
            ],
            'finance' => [
                'operational_income' => $operationalIncome,
                'operational_expense' => $operationalExpense,
                'net_profit' => $netProfit,
                'profit_margin_pct' => $profitMarginPct,
                'capital_injection' => $capitalInjection,
                'partner_withdrawal' => $partnerWithdrawal,
                'expense_breakdown' => $expenseBreakdown,
            ],
            'execution' => [
                'completed_tasks' => $completedTasks,
                'open_tasks' => $openTasks,
                'completion_rate_pct' => $taskCompletionRate,
                'hours_by_member' => $hoursByMember,
            ],
        ];
    }

    private function buildReportMessage(array $kpis, OpenRouterService $ai): string
    {
        $p = $kpis['production'];
        $f = $kpis['finance'];
        $e = $kpis['execution'];

        $fcrTargetMin = (float) config('farm.fcr.target_min', 1.8);
        $fcrTargetMax = (float) config('farm.fcr.target_max', 2.2);

        $fcrStr = $p['fcr'] !== null
            ? JalaliHelper::toPersianDigits($p['fcr']) . ($p['fcr'] <= $fcrTargetMax ? ' ✅ (مطلوب)' : ' ⚠️ (نیازمند بهینه‌سازی)')
            : 'ثبت‌نشده (برداشت/مصرف کافی ثبت نشده)';

        $profitSign = $f['net_profit'] < 0 ? '🔻 زیان عملیاتی: ' : '📈 سود خالص عملیاتی: ';
        $marginStr = $f['profit_margin_pct'] !== null
            ? ' (' . JalaliHelper::toPersianDigits($f['profit_margin_pct']) . '%)'
            : '';

        $lines = [
            "📊 <b>گزارش جامع هفتگی مدیریت و سرمایه‌گذاران</b>",
            "📅 <b>بازه زمانی:</b> {$kpis['period_label']}",
            '',
            '🏭 <b>شاخص‌های تولید و زیستی:</b>',
            '  • ظرفیت فعال سالن: ' . JalaliHelper::toPersianDigits($p['used_trays']) . '/' . JalaliHelper::toPersianDigits($p['total_trays']) . ' سینی (' . JalaliHelper::toPersianDigits($p['capacity_pct']) . '%)',
            '  • ناوگان ۵۰ توری مولد: ' . JalaliHelper::toPersianDigits($p['active_breeders']) . '/' . JalaliHelper::toPersianDigits($p['target_breeders']) . ' فعال | بچ‌های جدید هفته: ' . JalaliHelper::toPersianDigits($p['new_batches_count']),
            '  • برداشت لارو: ' . JalaliHelper::toPersianDigits($p['larvae_kg']) . ' کیلو | فراس: ' . JalaliHelper::toPersianDigits($p['frass_kg']) . ' کیلو',
            '  • مصرف سبوس: ' . JalaliHelper::toPersianDigits($p['bran_kg']) . ' کیلو | هویج/تفاله: ' . JalaliHelper::toPersianDigits($p['carrot_kg'] + $p['carrot_pulp_kg']) . ' کیلو',
            "  • ضریب تبدیل خوراک (FCR - هدف {$fcrTargetMin} تا {$fcrTargetMax}): <b>{$fcrStr}</b>",
            '  • موجودی موثر سبوس: ' . JalaliHelper::toPersianDigits($p['effective_bran_stock_kg']) . ' کیلو (Runway: ' . ($p['bran_runway_days'] !== null ? JalaliHelper::toPersianDigits($p['bran_runway_days']) . ' روز' : '—') . ')',
            '',
            '💰 <b>عملکرد مالی عملیاتی (بدون احتساب آورده/برداشت شرکا):</b>',
            '  • درآمد عملیاتی: <b>' . JalaliHelper::formatToman($f['operational_income']) . '</b>',
            '  • هزینه عملیاتی: <b>' . JalaliHelper::formatToman($f['operational_expense']) . '</b>',
            "  • {$profitSign}<b>" . JalaliHelper::formatToman(abs($f['net_profit'])) . "</b>{$marginStr}",
        ];

        if ($f['capital_injection'] > 0 || $f['partner_withdrawal'] > 0) {
            $lines[] = '  • 🏦 جریان سرمایه شرکا (مجزا از سود): آورده '
                . JalaliHelper::formatToman($f['capital_injection'])
                . ' | برداشت ' . JalaliHelper::formatToman($f['partner_withdrawal']);
        }

        if (! empty($f['expense_breakdown'])) {
            $topExpenses = collect($f['expense_breakdown'])
                ->map(fn ($amt, $cat) => TelegramBotService::escape((string) $cat) . ': ' . JalaliHelper::formatToman((int) $amt))
                ->implode(' | ');
            $lines[] = "  • سرفصل‌های عمده هزینه: {$topExpenses}";
        }

        $lines[] = '';
        $lines[] = '⏱ <b>بهره‌وری اجرایی و کارکرد تیم:</b>';
        $lines[] = '  • نرخ تکمیل وظایف: ' . JalaliHelper::toPersianDigits($e['completion_rate_pct'])
            . '% (' . JalaliHelper::toPersianDigits($e['completed_tasks']) . ' تکمیل / '
            . JalaliHelper::toPersianDigits($e['open_tasks']) . ' باز)';

        if (! empty($e['hours_by_member'])) {
            $hoursStr = collect($e['hours_by_member'])
                ->map(fn ($m) => TelegramBotService::escape($m['name']) . ': ' . JalaliHelper::toPersianDigits($m['hours']) . ' ساعت')
                ->implode(' | ');
            $lines[] = "  • ساعات حضور ثبت‌شده: {$hoursStr}";
        }

        $executiveSummary = $this->generateAiExecutiveBrief($kpis, $ai);
        $lines[] = '';
        $lines[] = '🧠 <b>جمع‌بندی و توصیه مدیریتی هفته:</b>';
        $lines[] = TelegramBotService::escape($executiveSummary);

        return implode("\n", $lines);
    }

    private function generateAiExecutiveBrief(array $kpis, OpenRouterService $ai): string
    {
        $systemPrompt = <<<'PROMPT'
You are a senior Agri-Tech COO & Financial Analyst writing a formal Persian executive summary for the 3 partners/investors of DreamWorm Mealworm Farm.
Write 3 concise, insightful Persian sentences (plain text only, NO markdown/HTML/asterisks).
Rules:
- NEVER use the word "کارگر".
- Comment strictly on the provided KPIs (operational profitability excluding capital injection, breeder fleet readiness, bran runway, FCR, and task completion).
- Give 1 concrete actionable recommendation for next week. Do NOT invent numbers.
PROMPT;

        $jsonContext = json_encode($kpis, JSON_UNESCAPED_UNICODE);
        $generated = $ai->generateText($systemPrompt, (string) $jsonContext, 260);

        if (filled($generated)) {
            return trim(strip_tags($generated));
        }

        return 'در هفته جاری داده‌های تولید و مالی با تفکیک دقیق عملیات از جریان سرمایه ثبت شد. توصیه می‌شود برای هفته آینده پایداری ناوگان ۵۰ توری مولد، ثبت منظم دما و رطوبت و پیگیری وظایف باز در اولویت جلسه هفتگی شرکا قرار گیرد.';
    }
}
