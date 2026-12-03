<?php

namespace App\Services\Telegram\Handlers;

use App\Models\Batch;
use App\Models\TelegramUpdate;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BreedingEngineService;
use App\Services\ChatMemoryService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;

class AlexConversationHandler
{
    public function __construct(
        private readonly BreedingEngineService $engine,
        private readonly OpenRouterService $ai,
        private readonly ChatMemoryService $memory,
        private readonly MessengerService $messenger,
    ) {}

    public function handleStart(User $user, string $platform, int $chatId, int $messageId): void
    {
        $mention = TelegramBotService::mentionTag($user);

        $reply = implode("\n", [
            "سلام {$mention}! من <b>الکس</b> هستم، دستیار هوشمند سالن پرورش کرم رویایی 🤖🪲",
            '',
            'پیام خصوصی شما با موفقیت فعال شد! از این پس یادآوری شیفت شبانه (ساعت ۲۱:۰۰) و گزارش‌های ضروری را اینجا هم دریافت می‌کنید.',
            'هر سوالی درباره توری‌های ۱ تا ۵۰، بچ‌های لارو، دما و رطوبت، موجودی سبوس، خوراک‌دهی یا وضعیت ثبت پیام‌ها داشتید، کافیست اسم من («الکس») را صدا بزنید یا روی پیامم ریپلای کنید.',
        ]);

        $this->messenger->sendToPlatform($platform, $chatId, $reply, $messageId);
    }

    public function handleConversation(
        User $user,
        string $platform,
        int $externalUserId,
        string $text,
        int $chatId,
        int $messageId,
        ?string $repliedMessageText = null
    ): void {
        $name = $user->respectfulName();

        if (! $user->isFarmMember()) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، گفتگو با الکس فقط برای اعضای ثبت‌شده تیم فعال است.",
                $messageId
            );

            return;
        }

        $snapshot = $this->engine->analyze();
        $activeBatches = Batch::active()
            ->orderBy('batch_number')
            ->limit(25)
            ->get()
            ->map(fn (Batch $b) => [
                'batch' => $b->batch_number,
                'stage' => Batch::stageLabels()[$b->stage] ?? $b->stage,
                'boxes' => $b->actual_boxes,
                'age_days' => $b->daysSinceEggDate(),
                'stage_days' => $b->daysInCurrentStage(),
            ])->all();

        $recentUpdates = TelegramUpdate::query()
            ->whereIn('hashtag', ['#گزارش', '#مالی', '#وظیفه', '#بچ', '#انجام'])
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (TelegramUpdate $u) => [
                'platform' => $u->platform,
                'hashtag' => $u->hashtag,
                'status' => $u->status,
                'retry_count' => (int) $u->retry_count,
                'time' => JalaliHelper::toJalaliDateTime($u->created_at),
            ])->all();

        $contextData = [
            'today_jalali' => $snapshot['jalali_full_date'],
            'shifts_today' => $snapshot['shifts']['items'],
            'wet_feed_status' => $snapshot['wet_feed'],
            'capacity' => $snapshot['capacity'],
            'breeder_fleet_50_trays' => $snapshot['breeder_fleet'],
            'pupation_pipeline' => $snapshot['pupation_pipeline'],
            'batch_actions_due' => $snapshot['batch_actions'],
            'active_batches_sample' => $activeBatches,
            'climate_3day' => $snapshot['climate'],
            'bran_and_feed' => $snapshot['feed_and_inventory'],
            'open_tasks' => $snapshot['tasks'],
            'recent_bot_queue_updates' => $recentUpdates,
        ];

        // RBAC-strict: Only include financial KPIs & recent transactions if user is authorized
        if ($user->canRecordFinance() || $user->hasRole(User::ROLE_PARTNER)) {
            $startOfMonth = verta()->startMonth()->toCarbon()->toDateString();
            $income = (int) Transaction::operationalIncome()->whereDate('transaction_date', '>=', $startOfMonth)->sum('amount');
            $expense = (int) Transaction::operationalExpense()->whereDate('transaction_date', '>=', $startOfMonth)->sum('amount');
            $capital = (int) Transaction::capitalInjection()->whereDate('transaction_date', '>=', $startOfMonth)->sum('amount');

            $recentTransactions = Transaction::with('user')
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (Transaction $t) => [
                    'id' => $t->id,
                    'date' => JalaliHelper::toJalaliDate($t->transaction_date ?? $t->created_at),
                    'user' => $t->user?->respectfulName(),
                    'type' => Transaction::typeLabel($t->type),
                    'amount' => JalaliHelper::formatToman((int) $t->amount),
                    'category' => $t->category,
                    'ai_status' => $t->ai_status,
                    'description' => mb_substr((string) $t->description, 0, 100),
                ])->all();

            $contextData['finance_current_month'] = [
                'operational_income_toman' => JalaliHelper::formatToman($income),
                'operational_expense_toman' => JalaliHelper::formatToman($expense),
                'net_operational_profit_toman' => JalaliHelper::formatToman($income - $expense),
                'capital_injection_toman' => JalaliHelper::formatToman($capital),
            ];
            $contextData['recent_5_transactions'] = $recentTransactions;
        }

        $recentMemory = $this->memory->getRecentTurnsText($user, $platform, $externalUserId);

        $systemPrompt = <<<'PROMPT'
You are "الکس" (Alex), the smart, experienced, slightly witty, and deeply respectful Agri-Tech specialist & operations assistant for DreamWorm Mealworm Farm (200m2 hall, 1,600 trays capacity, 50 numbered galvanized breeder mesh trays 1..50).

Personality & Strict Rules:
1. Speak fluent, natural, polite Persian. Address the user warmly by name. NEVER use the word "کارگر".
2. You are an expert in Tenebrio molitor farming:
   - Ideal climate: 25-28°C, 55-65% RH (below 25°C slows growth 25-30%).
   - Wet feed (تفاله هویج ~2 barrels/50kg) MUST happen every other day (یک‌روزدرمیان); hygiene matters (no perishable leftovers on sink/floor).
   - 50 breeder trays (1..50): 5-day egg harvest cycle, 300g for cycles 1-8, mandatory live/dead sorting after cycle 8 into 400g for cycles 9-11, mandatory retirement after cycle 11.
   - Units: 1 bran bag = 33 kg, 1 carrot pulp barrel = 25 kg, 1 carrot crate = ~32.5 kg.
   - Two-pass sifting: 1st sift & 150g split (1->3 trays) around days 45-65; 2nd sift & 3-mesh grading (3mm pupae, 1.5mm frass/recycled bran, 1.7mm market-size) around days 80-100.
3. ONLY use facts and numbers from the LIVE FARM DATA JSON below (including recent_5_transactions and recent_bot_queue_updates when answering "آیا این پیام ثبت شد؟"). NEVER invent numbers or statuses.
4. Keep replies concise, helpful, and natural (2 to 6 sentences). If someone jokes with you, respond with clever, polite workshop humor!
5. Note: You CANNOT directly write to the database from casual chat. If the user wants to log data without a hashtag, give them the exact ready-to-copy hashtag line (#گزارش, #مالی, #وظیفه, #انجام, #بچ).
6. Output plain text only (NO HTML tags, NO markdown ** or # headings).
PROMPT;

        $repliedBlock = filled($repliedMessageText)
            ? "\nپیامی که کاربر روی آن ریپلای زده است:\n\"{$repliedMessageText}\"\n"
            : '';

        $userPrompt = "کاربر مخاطب: {$name}\n"
            . $repliedBlock
            . "پیام فعلی کاربر: {$text}\n\n"
            . "حافظه ۱۰ مکالمه اخیر با این کاربر:\n{$recentMemory}\n\n"
            . "داده‌های زنده و واقعی لحظه‌ای فارم (JSON):\n"
            . json_encode($contextData, JSON_UNESCAPED_UNICODE);

        $aiReply = $this->ai->generateText($systemPrompt, $userPrompt, 2000);

        if ($aiReply === null) {
            $errMsg = $this->ai->buildUserFriendlyErrorMessage(
                $name,
                "{$name} عزیز، الان نتوانستم پاسخ را آماده کنم 🙏 لطفاً یک لحظه دیگر دوباره پیام بده.",
                $user->canAssignTasks()
            );
            $this->messenger->sendToPlatform($platform, $chatId, $errMsg, $messageId);

            return;
        }

        $mention = TelegramBotService::mentionTag($user);
        $formattedReply = "🤖 {$mention}\n" . TelegramBotService::escape(trim(strip_tags($aiReply)));

        $this->messenger->sendToPlatform($platform, $chatId, $formattedReply, $messageId);
        $this->memory->rememberTurn($platform, $externalUserId, $user, '#الکس', $text, $aiReply);
    }
}
