<?php

namespace App\Services\Telegram\Handlers;

use App\Models\DailyReport;
use App\Models\InventoryMovement;
use App\Models\Task;
use App\Models\TelegramUpdate;
use App\Models\User;
use App\Models\WorkSession;
use App\Services\ChatMemoryService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;

class ReportHashtagHandler
{
    public function __construct(
        private readonly OpenRouterService $ai,
        private readonly ChatMemoryService $memory,
        private readonly MessengerService $messenger,
    ) {}

    /**
     * Returns 'completed', 'retry', or 'failed'.
     */
    public function handle(
        User $user,
        string $platform,
        int $externalUserId,
        string $text,
        int $chatId,
        int $messageId,
        ?TelegramUpdate $updateRecord = null
    ): string {
        $name = $user->respectfulName();
        $botReplyId = $updateRecord?->bot_reply_message_id;

        if (! $user->isFarmMember()) {
            $msg = "{$name} عزیز، دسترسی ثبت گزارش تولید برای حساب شما فعال نیست.";
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $msg, false);

            return 'failed';
        }

        $todayCarbon = JalaliHelper::today();
        $today = $todayCarbon->toDateString();

        // 1) Optimistic Draft Creation (Zero Data Loss)
        $report = DailyReport::firstOrCreate(
            [
                'platform' => $platform,
                'telegram_message_id' => $messageId,
            ],
            [
                'user_id' => $user->id,
                'report_date' => $today,
                'raw_message' => $text,
                'notes' => $text,
                'ai_status' => 'pending',
            ]
        );

        if ($report->ai_status === 'completed') {
            return 'completed';
        }

        $systemPrompt = <<<'PROMPT'
You are a Persian data extraction parser for an industrial mealworm (Tenebrio molitor) farm.
Extract production metrics from the Persian daily report into STRICT JSON only (no markdown, no explanation).

Rules:
- bran_bags: number of bran bags (گونی سبوس) if mentioned in bags, else null
- bran_kg: number of bran kg if mentioned explicitly in kg/کیلو, else null
- carrot_crates: number of fresh carrot crates/bags (لاغه هویج / کیسه هویج) if mentioned, else null
- carrot_kg: number of fresh carrot kg if mentioned explicitly in kg/کیلو, else null
- carrot_pulp_barrels: number of carrot pulp barrels (بشکه تفاله / تفاله ۳ تا بشکه) if mentioned in barrels, else null
- carrot_pulp_kg: number of carrot pulp kg (تفاله هویج به کیلو) if mentioned explicitly in kg, else null
- larvae_harvested_kg: kg of harvested larvae (برداشت لارو), default 0
- frass_kg: kg of harvested frass/manure (کود/فراس/الک), default 0
- temperature: room temperature in Celsius (دما), else null
- humidity: relative humidity percentage (رطوبت), else null
- work_hours: total work hours mentioned (either explicit like "۳ ساعت + ۲ ساعت = 5", OR a time range like "از ساعت ۱۲ تا ۲۳" -> 23 - 12 = 11), else null
- mortality_status: one of "normal", "low", "elevated", "critical" (based on تلفات/مرگ‌ومیر), default "normal"
- notes: short clean Persian summary of observations/activities, else null

Return exact JSON keys:
{"bran_bags":null,"bran_kg":null,"carrot_crates":null,"carrot_kg":null,"carrot_pulp_barrels":null,"carrot_pulp_kg":null,"larvae_harvested_kg":0,"frass_kg":0,"temperature":null,"humidity":null,"work_hours":null,"mortality_status":"normal","notes":null}
PROMPT;

        $parsed = $this->ai->extractJson($systemPrompt, $text);

        if ($parsed === null) {
            if ($this->ai->isRetryableError() && $updateRecord !== null) {
                return 'retry';
            }

            $report->update(['ai_status' => 'failed']);
            $errMsg = $this->ai->buildUserFriendlyErrorMessage(
                $name,
                "{$name} عزیز، در خواندن متن گزارش مشکلی پیش آمد 🙏 لطفاً یک‌بار دیگر اعداد دما، رطوبت یا مصرف سبوس/هویج را شفاف‌تر ارسال بفرمایید.",
                $user->canAssignTasks()
            );

            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $errMsg, false);

            return 'failed';
        }

        $branBagKg = (float) config('farm.units.bran_bag_kg', 33.0);
        $pulpBarrelKg = (float) config('farm.units.carrot_pulp_barrel_kg', 25.0);
        $carrotCrateKg = (float) config('farm.units.carrot_crate_kg', 32.5);

        $branKg = round(
            max(0, (float) ($parsed['bran_kg'] ?? 0)) + (max(0, (float) ($parsed['bran_bags'] ?? 0)) * $branBagKg),
            2
        );
        $carrotKg = round(
            max(0, (float) ($parsed['carrot_kg'] ?? 0)) + (max(0, (float) ($parsed['carrot_crates'] ?? 0)) * $carrotCrateKg),
            2
        );
        $carrotPulpKg = round(
            max(0, (float) ($parsed['carrot_pulp_kg'] ?? 0)) + (max(0, (float) ($parsed['carrot_pulp_barrels'] ?? 0)) * $pulpBarrelKg),
            2
        );
        $larvaeKg = round(max(0, (float) ($parsed['larvae_harvested_kg'] ?? 0)), 2);
        $frassKg = round(max(0, (float) ($parsed['frass_kg'] ?? 0)), 2);

        $workHours = isset($parsed['work_hours']) && is_numeric($parsed['work_hours'])
            ? round(min(24.0, max(0.0, (float) $parsed['work_hours'])), 1)
            : null;

        $temperature = isset($parsed['temperature']) && is_numeric($parsed['temperature'])
            ? round((float) $parsed['temperature'], 1)
            : null;
        $humidity = isset($parsed['humidity']) && is_numeric($parsed['humidity'])
            ? round((float) $parsed['humidity'], 1)
            : null;

        $allowedMortality = ['normal', 'low', 'elevated', 'critical'];
        $mortality = in_array($parsed['mortality_status'] ?? 'normal', $allowedMortality, true)
            ? $parsed['mortality_status']
            : 'normal';

        $notes = trim((string) ($parsed['notes'] ?? ''));

        $report->update([
            'bran_kg' => $branKg,
            'carrot_kg' => $carrotKg,
            'carrot_pulp_kg' => $carrotPulpKg,
            'larvae_harvested_kg' => $larvaeKg,
            'frass_kg' => $frassKg,
            'temperature' => $temperature,
            'humidity' => $humidity,
            'mortality_status' => $mortality,
            'notes' => $notes !== '' ? $notes : null,
            'ai_status' => 'completed',
        ]);

        if ($branKg > 0 && ! InventoryMovement::where('reference_type', 'daily_report')->where('reference_id', $report->id)->exists()) {
            InventoryMovement::create([
                'item' => InventoryMovement::ITEM_BRAN,
                'movement_type' => InventoryMovement::TYPE_OUT,
                'quantity_kg' => $branKg,
                'signed_quantity_kg' => -$branKg,
                'reference_type' => 'daily_report',
                'reference_id' => $report->id,
                'user_id' => $user->id,
                'movement_date' => $report->report_date->toDateString(),
                'notes' => "مصرف روزانه گزارش #{$report->id}",
            ]);
        }

        $workSessionCreated = false;
        if ($workHours !== null && $workHours > 0) {
            $tag = "[report:#{$report->id}]";
            if (! WorkSession::where('user_id', $user->id)->where('description', 'like', "%{$tag}%")->exists()) {
                $start = $report->report_date->copy()->timezone(JalaliHelper::TIMEZONE)->setTime(9, 0);
                $end = $start->copy()->addMinutes((int) round($workHours * 60));

                WorkSession::create([
                    'user_id' => $user->id,
                    'start_time' => $start,
                    'end_time' => $end,
                    'description' => "ثبت خودکار از #گزارش {$tag}: " . ($notes !== '' ? $notes : 'فعالیت کارگاهی'),
                ]);
                $workSessionCreated = true;
            }
        }

        $aiReminder = $this->buildPersonalizedReminder($user, $report, $platform, $externalUserId);

        $jalaliDate = JalaliHelper::toJalaliDate($report->report_date);
        $lines = [
            "✅ <b>گزارش تولید ثبت شد</b> ({$jalaliDate})",
            '👤 <b>ثبت‌کننده:</b> ' . TelegramBotService::escape($name),
        ];

        if ($branKg > 0) {
            $lines[] = '🌾 <b>سبوس:</b> ' . JalaliHelper::toPersianDigits($branKg) . ' کیلوگرم';
        }
        if ($carrotKg > 0) {
            $lines[] = '🥕 <b>هویج تازه:</b> ' . JalaliHelper::toPersianDigits($carrotKg) . ' کیلوگرم';
        }
        if ($carrotPulpKg > 0) {
            $lines[] = '🥣 <b>تفاله هویج:</b> ' . JalaliHelper::toPersianDigits($carrotPulpKg) . ' کیلوگرم';
        }
        if ($larvaeKg > 0) {
            $lines[] = '🪱 <b>برداشت لارو:</b> ' . JalaliHelper::toPersianDigits($larvaeKg) . ' کیلوگرم';
        }
        if ($frassKg > 0) {
            $lines[] = '🌱 <b>فراس (کود):</b> ' . JalaliHelper::toPersianDigits($frassKg) . ' کیلوگرم';
        }
        if ($workSessionCreated) {
            $lines[] = '⏱ <b>ساعت کارکرد:</b> ' . JalaliHelper::toPersianDigits($workHours) . ' ساعت (در جلسات کاری ثبت شد)';
        }
        if ($temperature !== null || $humidity !== null) {
            $tStr = $temperature !== null ? JalaliHelper::toPersianDigits($temperature) . '°C' : '—';
            $hStr = $humidity !== null ? JalaliHelper::toPersianDigits($humidity) . '%' : '—';
            $lines[] = "🌡 <b>شرایط سالن:</b> دما {$tStr} | رطوبت {$hStr}";
        }
        if (! empty($report->notes)) {
            $lines[] = '📝 <b>توضیحات:</b> ' . TelegramBotService::escape($report->notes);
        }

        if ($aiReminder !== null) {
            $lines[] = '';
            $lines[] = '💡 ' . TelegramBotService::escape($aiReminder);
        }

        $reply = implode("\n", $lines);
        $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $reply);
        $this->memory->rememberTurn($platform, $externalUserId, $user, '#گزارش', $text, strip_tags($reply));

        return 'completed';
    }

    private function buildPersonalizedReminder(User $user, DailyReport $report, string $platform, int $externalUserId): ?string
    {
        $openTasks = Task::open()
            ->where('assignee_id', $user->id)
            ->orderBy('deadline')
            ->limit(5)
            ->get()
            ->map(fn (Task $t) => "{$t->code}: {$t->description}")
            ->implode(' | ');

        $recentLogs = DailyReport::query()
            ->where('user_id', $user->id)
            ->where('ai_status', 'completed')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (DailyReport $r) => JalaliHelper::toJalaliDate($r->report_date) . " (دما:{$r->temperature}, سبوس:{$r->bran_kg}kg, لارو:{$r->larvae_harvested_kg}kg)")
            ->implode(' | ');

        $recentMemory = $this->memory->getRecentTurnsText($user, $platform, $externalUserId);

        $systemPrompt = <<<'PROMPT'
You are "الکس", a respectful, supportive Iranian Agri-Tech operations assistant for a mealworm farm.
Write ONE short, warm, respectful Persian reminder (max 2 sentences, plain text only) addressed to the team member.
Rules:
- NEVER use the word "کارگر".
- Reference any relevant open task or climate/production observation (ideal temp 25-28°C, humidity 55-65%) if helpful.
- Do not invent dates or numbers.
PROMPT;

        $context = "نام عضو تیم: {$user->respectfulName()}\n"
            . "گزارش امروز: دما={$report->temperature}, رطوبت={$report->humidity}, مصرف سبوس={$report->bran_kg}kg, تلفات={$report->mortality_status}\n"
            . 'وظایف باز ایشان: ' . ($openTasks !== '' ? $openTasks : 'ندارد') . "\n"
            . "۵ گزارش اخیر ایشان: {$recentLogs}\n"
            . "حافظه مکالمات اخیر:\n{$recentMemory}";

        return $this->ai->generateText($systemPrompt, $context, 1800);
    }
}
