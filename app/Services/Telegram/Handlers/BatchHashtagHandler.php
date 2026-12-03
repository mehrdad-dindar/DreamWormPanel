<?php

namespace App\Services\Telegram\Handlers;

use App\Models\Batch;
use App\Models\BreederTray;
use App\Models\TelegramUpdate;
use App\Models\User;
use App\Services\ChatMemoryService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Support\JalaliHelper;
use Carbon\Carbon;

class BatchHashtagHandler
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

        if (! $user->canManageBatches()) {
            $msg = "{$name} عزیز، ثبت و ویرایش دسته‌های تولید (#بچ) برای مدیر اجرایی و تیم تولید فعال است.";
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $msg, false);

            return 'failed';
        }

        if (Batch::where('platform', $platform)->where('telegram_message_id', $messageId)->exists()) {
            return 'completed';
        }

        $systemPrompt = <<<'PROMPT'
You are a Persian operations parser for a Mealworm farm with TWO distinct concepts:
1) 50 permanent numbered breeder mesh trays (توری مولد / باکس مولد) numbered strictly 1 to 50.
2) Larval/egg/pupae production cohorts (بچ / سینی پرورشی) numbered e.g. 122, 123, etc.

Extract the message into STRICT JSON only.

Actions:
- "stock_trays": fill/stock numbered breeder trays 1..50 with young beetles (300g standard). Example: "توری ۱ تا ۱۰ با سوسک جوان پر شد"
- "egg_harvest": harvest eggs from numbered breeder trays 1..50 (5-day cycle; increments egg_harvest_count) AND optionally create new egg_micro trays
- "breeder_sort": log live/dead separation (زنده‌مرده‌گیری) after cycle 8 on breeder trays; some trays stay active at 400g (tray_ranges) and leftover trays become empty (emptied_tray_ranges)
- "retire_trays": retire/empty breeder trays 1..50 after cycle 11
- "pupation": log pupae collection (شفیره‌گیری) from a larvae batch with weight in grams and quality ("high", "medium", "low")
- "create_batch": register a new larval/egg/pupa batch
- "split": split dense larvae batch into more trays
- "update_stage": transition larval/pupa batch stage ("egg_micro", "larvae", "pupa")
- "harvest": log commercial harvest of a larval batch (larvae kg / frass kg)
- "retire_batch": mark a production batch as culled/retired

Fields:
- action: one of the above
- tray_ranges: array of tray numbers or ranges 1..50 (e.g. ["1-10", "15"]), empty [] if none
- emptied_tray_ranges: array of tray numbers/ranges emptied during breeder_sort, empty [] if none
- batch_numbers: array of production batch numbers (for larval/pupa batches), empty [] if none
- source_batch_number: integer if a source batch is mentioned, else null
- stage: one of "egg_micro", "larvae", "pupa", else null
- actual_boxes: integer count of new/added production trays (سینی) if mentioned, else null
- grams_per_tray: integer (300 or 400) if mentioned, else null
- pupa_weight_grams: integer weight of pupae in grams, else null
- pupa_quality: "high", "medium", or "low", else null
- harvested_larvae_kg: float if mentioned, else null
- frass_kg: float if mentioned, else null
- notes: short clean Persian summary, else null

JSON format:
{"action":"create_batch","tray_ranges":[],"emptied_tray_ranges":[],"batch_numbers":[],"source_batch_number":null,"stage":null,"actual_boxes":null,"grams_per_tray":null,"pupa_weight_grams":null,"pupa_quality":null,"harvested_larvae_kg":null,"frass_kg":null,"notes":null}
PROMPT;

        $parsed = $this->ai->extractJson($systemPrompt, $text);

        if ($parsed === null) {
            if ($this->ai->isRetryableError() && $updateRecord !== null) {
                return 'retry';
            }

            $errMsg = $this->ai->buildUserFriendlyErrorMessage(
                $name,
                "{$name} عزیز، پیام #بچ قابل تشخیص نبود 🙏 لطفاً شماره توری (۱ تا ۵۰) یا شماره بچ و تعداد سینی را واضح‌تر بفرمایید.",
                $user->canAssignTasks()
            );
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $errMsg, false);

            return 'failed';
        }

        $trayNumbers = $this->expandTrayNumbers($parsed['tray_ranges'] ?? []);
        $emptiedTrayNumbers = $this->expandTrayNumbers($parsed['emptied_tray_ranges'] ?? []);
        $batchNumbers = $this->extractBatchNumbers($parsed);
        $action = $parsed['action'] ?? 'create_batch';
        $today = JalaliHelper::today();

        $reply = match ($action) {
            'stock_trays' => $this->handleStockTrays($parsed, $trayNumbers, $today),
            'egg_harvest' => $this->handleEggHarvest($user, $platform, $parsed, $trayNumbers, $today, $messageId),
            'breeder_sort' => $this->handleBreederSort($parsed, $trayNumbers, $emptiedTrayNumbers, $today),
            'retire_trays' => $this->handleRetireTrays($trayNumbers),
            'pupation' => $this->handlePupation($user, $platform, $parsed, $batchNumbers, $today, $messageId),
            'split' => $this->handleSplit($user, $platform, $parsed, $batchNumbers, $today, $messageId),
            'update_stage' => $this->handleStageUpdate($parsed, $batchNumbers, $today),
            'harvest' => $this->handleHarvest($parsed, $batchNumbers),
            'retire_batch' => $this->handleRetireBatch($parsed, $batchNumbers),
            default => $this->handleCreateBatch($user, $platform, $parsed, $batchNumbers, $today, $messageId),
        };

        $reply .= "\n\n" . $this->fleetUtilizationFooter();

        $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $reply);
        $this->memory->rememberTurn($platform, $externalUserId, $user, '#بچ', $text, strip_tags($reply));

        return 'completed';
    }

    private function expandTrayNumbers(mixed $rawRanges): array
    {
        if (! is_array($rawRanges)) {
            $rawRanges = [$rawRanges];
        }

        $maxTray = (int) config('farm.breeding.target_breeder_boxes', 50);
        $numbers = [];

        foreach ($rawRanges as $item) {
            $str = JalaliHelper::toEnglishDigits(trim((string) $item));
            $str = str_replace(['تا', '..', '—', '–'], '-', $str);

            if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $str, $m) === 1) {
                $from = max(1, min((int) $m[1], (int) $m[2]));
                $to = min($maxTray, max((int) $m[1], (int) $m[2]));
                for ($i = $from; $i <= $to; $i++) {
                    $numbers[] = $i;
                }
            } elseif (preg_match_all('/\d+/', $str, $matches) > 0) {
                foreach ($matches[0] as $num) {
                    $n = (int) $num;
                    if ($n >= 1 && $n <= $maxTray) {
                        $numbers[] = $n;
                    }
                }
            }
        }

        $numbers = array_values(array_unique($numbers));
        sort($numbers);

        return $numbers;
    }

    private function extractBatchNumbers(array $parsed): array
    {
        $raw = $parsed['batch_numbers'] ?? [];
        if (! is_array($raw)) {
            $raw = [$raw];
        }

        if (isset($parsed['batch_number'])) {
            $raw[] = $parsed['batch_number'];
        }

        return collect($raw)
            ->filter(fn ($n) => is_numeric($n) && (int) $n > 0)
            ->map(fn ($n) => (int) $n)
            ->unique()
            ->values()
            ->all();
    }

    private function handleStockTrays(array $parsed, array $trayNumbers, Carbon $today): string
    {
        if (empty($trayNumbers)) {
            return '⚠️ لطفاً شماره توری‌های مولد (۱ تا ۵۰) که با سوسک جوان پر شده‌اند را مشخص بفرمایید.';
        }

        $interval = (int) config('farm.breeding.egg_harvest_interval_days', 5);
        $grams = (int) ($parsed['grams_per_tray'] ?? config('farm.breeding.breeder_box_grams_standard', 300));
        $sourcePupaBatch = ! empty($parsed['source_batch_number'])
            ? Batch::where('batch_number', (int) $parsed['source_batch_number'])->first()
            : null;

        BreederTray::whereIn('tray_number', $trayNumbers)->update([
            'status' => BreederTray::STATUS_ACTIVE,
            'egg_harvest_count' => 0,
            'grams_per_tray' => $grams,
            'stocked_at' => $today->toDateString(),
            'last_egg_harvest_at' => null,
            'next_egg_harvest_at' => $today->copy()->addDays($interval)->toDateString(),
            'source_pupa_batch_id' => $sourcePupaBatch?->id,
            'notes' => $parsed['notes'] ?? null,
        ]);

        if ($sourcePupaBatch && $sourcePupaBatch->stage === Batch::STAGE_PUPA) {
            $sourcePupaBatch->update(['status' => Batch::STATUS_COMPLETED]);
        }

        $rangeText = BreederTray::formatTrayNumbers($trayNumbers);
        $nextDate = JalaliHelper::toJalaliDate($today->copy()->addDays($interval));

        return "🪲 <b>توری‌های مولد با سوسک جوان شارژ شدند</b>\n"
            . "🔢 <b>توری‌های:</b> {$rangeText} (" . JalaliHelper::toPersianDigits(count($trayNumbers)) . " توری)\n"
            . '⚖️ <b>تراکم هر توری:</b> ' . JalaliHelper::toPersianDigits($grams) . " گرم\n"
            . "📅 <b>اولین تخم‌گیری (۵ روزه):</b> {$nextDate}";
    }

    private function handleEggHarvest(
        User $user,
        string $platform,
        array $parsed,
        array $trayNumbers,
        Carbon $today,
        int $messageId
    ): string {
        $trays = ! empty($trayNumbers)
            ? BreederTray::inUse()->whereIn('tray_number', $trayNumbers)->orderBy('tray_number')->get()
            : BreederTray::dueForHarvest($today)->orderBy('tray_number')->get();

        if ($trays->isEmpty()) {
            return '⚠️ توری مولد فعالی برای ثبت تخم‌گیری پیدا نشد. لطفاً شماره توری‌ها (مثلاً ۱ تا ۱۰) را مشخص بفرمایید.';
        }

        $interval = (int) config('farm.breeding.egg_harvest_interval_days', 5);
        $sortCycle = (int) config('farm.breeding.breeder_sort_after_cycle', 8);
        $retireCycle = (int) config('farm.breeding.breeder_retire_after_cycle', 11);

        $cycleGroups = [];
        $sortAlerts = [];
        $retireAlerts = [];

        foreach ($trays as $tray) {
            $newCount = $tray->egg_harvest_count + 1;
            $nextDate = $newCount >= $retireCycle ? null : $today->copy()->addDays($interval)->toDateString();
            $newStatus = ($newCount === $sortCycle) ? BreederTray::STATUS_SORTING : BreederTray::STATUS_ACTIVE;

            $tray->update([
                'status' => $newStatus,
                'egg_harvest_count' => $newCount,
                'last_egg_harvest_at' => $today->toDateString(),
                'next_egg_harvest_at' => $nextDate,
                'notes' => $parsed['notes'] ?? $tray->notes,
            ]);

            $cycleGroups[$newCount][] = $tray->tray_number;

            if ($newCount === $sortCycle) {
                $sortAlerts[] = $tray->tray_number;
            } elseif ($newCount >= $retireCycle) {
                $retireAlerts[] = $tray->tray_number;
            }
        }

        $nextJalali = JalaliHelper::toJalaliDate($today->copy()->addDays($interval));
        $lines = ['🥚 <b>تخم‌گیری توری‌های مولد ثبت شد:</b>'];

        foreach ($cycleGroups as $cycle => $numbers) {
            $rangeStr = BreederTray::formatTrayNumbers($numbers);
            $nextInfo = $cycle >= $retireCycle ? 'پایان دوره (آماده خروج)' : "نوبت بعدی: {$nextJalali}";
            $lines[] = "• توری <b>{$rangeStr}</b> ← تخم‌ریزی <b>"
                . JalaliHelper::toPersianDigits($cycle)
                . " از ۱۱</b> | {$nextInfo}";
        }

        if (! empty($parsed['actual_boxes']) && (int) $parsed['actual_boxes'] > 0) {
            $newBatchNumber = (Batch::max('batch_number') ?? 0) + 1;
            $eggBoxes = (int) $parsed['actual_boxes'];
            $sourceRange = BreederTray::formatTrayNumbers($trays->pluck('tray_number'));

            Batch::create([
                'batch_number' => $newBatchNumber,
                'platform' => $platform,
                'stage' => Batch::STAGE_EGG_MICRO,
                'status' => Batch::STATUS_ACTIVE,
                'egg_date' => $today->toDateString(),
                'stage_started_at' => $today->toDateString(),
                'actual_boxes' => $eggBoxes,
                'expected_harvest_date' => $today->copy()->addDays(85)->toDateString(),
                'watering_dates' => Batch::calculateDates('water', $today, 14, 1),
                'feeding_dates' => Batch::calculateDates('feed', $today, 22, 2),
                'fertilization_dates' => Batch::calculateDates('fertilize', $today, 2, 20),
                'notes' => "حاصل تخم‌گیری توری‌های مولد: {$sourceRange}",
                'telegram_message_id' => $messageId,
                'created_by' => $user->id,
            ]);

            $lines[] = '';
            $lines[] = "🌱 بچ تخم و ریزلارو جدید <b>#{$newBatchNumber}</b> با <b>"
                . JalaliHelper::toPersianDigits($eggBoxes)
                . ' سینی</b> ثبت شد.';
        }

        if (! empty($sortAlerts)) {
            $lines[] = '';
            $lines[] = '🚨 <b>هشدار حیاتی سیکل ۸ (توری‌های ' . BreederTray::formatTrayNumbers($sortAlerts) . '):</b> لطفاً <b>زنده‌مرده‌گیری</b> انجام شود و سوسک‌های زنده به صورت <b>۴۰۰ گرمی</b> در توری بستر ریخته شوند.';
        }

        if (! empty($retireAlerts)) {
            $lines[] = '';
            $lines[] = '🛑 <b>هشدار خروج از چرخه (توری‌های ' . BreederTray::formatTrayNumbers($retireAlerts) . ' - سیکل ۱۱):</b> دوره بهره‌وری این توری‌ها به پایان رسید و باید خالی و جایگزین شوند.';
        }

        return implode("\n", $lines);
    }

    private function handleBreederSort(array $parsed, array $trayNumbers, array $emptiedTrayNumbers, Carbon $today): string
    {
        $keptNumbers = array_values(array_diff($trayNumbers, $emptiedTrayNumbers));

        if (empty($keptNumbers) && empty($emptiedTrayNumbers)) {
            return '⚠️ لطفاً شماره توری‌های زنده‌مرده‌گیری شده (و در صورت خالی شدن توری، شماره توری‌های خالی‌شده) را مشخص بفرمایید.';
        }

        $interval = (int) config('farm.breeding.egg_harvest_interval_days', 5);
        $gramsLate = (int) ($parsed['grams_per_tray'] ?? config('farm.breeding.breeder_box_grams_late', 400));
        $lines = ['✅ <b>نتیجه زنده‌مرده‌گیری ثبت شد:</b>'];

        if (! empty($keptNumbers)) {
            BreederTray::whereIn('tray_number', $keptNumbers)->update([
                'status' => BreederTray::STATUS_ACTIVE,
                'grams_per_tray' => $gramsLate,
                'next_egg_harvest_at' => $today->copy()->addDays($interval)->toDateString(),
                'notes' => $parsed['notes'] ?? null,
            ]);

            $lines[] = '• توری‌های <b>' . BreederTray::formatTrayNumbers($keptNumbers) . "</b> ← تجمیع <b>{$gramsLate} گرمی</b> (سیکل ۹ تا ۱۱)";
        }

        if (! empty($emptiedTrayNumbers)) {
            $this->emptyTrays($emptiedTrayNumbers);
            $lines[] = '• توری‌های <b>' . BreederTray::formatTrayNumbers($emptiedTrayNumbers) . '</b> ← خالی شدند (آماده سوسک جوان)';
        }

        return implode("\n", $lines);
    }

    private function handleRetireTrays(array $trayNumbers): string
    {
        if (empty($trayNumbers)) {
            return '⚠️ لطفاً شماره توری‌هایی (۱ تا ۵۰) که از چرخه خارج شدند را مشخص بفرمایید.';
        }

        $this->emptyTrays($trayNumbers);

        return '🛑 <b>توری‌های ' . BreederTray::formatTrayNumbers($trayNumbers) . ' از چرخه مولد خارج و خالی شدند (آماده جایگزینی با سوسک جوان).</b>';
    }

    private function emptyTrays(array $trayNumbers): void
    {
        BreederTray::whereIn('tray_number', $trayNumbers)->update([
            'status' => BreederTray::STATUS_EMPTY,
            'egg_harvest_count' => 0,
            'grams_per_tray' => 0,
            'stocked_at' => null,
            'last_egg_harvest_at' => null,
            'next_egg_harvest_at' => null,
            'source_pupa_batch_id' => null,
        ]);
    }

    private function handleCreateBatch(
        User $user,
        string $platform,
        array $parsed,
        array $batchNumbers,
        Carbon $today,
        int $messageId
    ): string {
        $requestedNumber = $batchNumbers[0] ?? null;
        $nextNumber = $requestedNumber ?? ((Batch::max('batch_number') ?? 0) + 1);

        if ($requestedNumber !== null && Batch::where('batch_number', $requestedNumber)->exists()) {
            $suggested = (Batch::max('batch_number') ?? 0) + 1;

            return "⚠️ <b>شماره بچ #{$requestedNumber} قبلاً ثبت شده است.</b>\nبرای بچ پرورشی جدید لطفاً از شماره آزاد (مثلاً <b>#{$suggested}</b>) استفاده بفرمایید.";
        }

        $stage = in_array($parsed['stage'] ?? '', [Batch::STAGE_EGG_MICRO, Batch::STAGE_LARVAE, Batch::STAGE_PUPA], true)
            ? $parsed['stage']
            : Batch::STAGE_EGG_MICRO;

        $boxes = max(1, (int) ($parsed['actual_boxes'] ?? 1));
        $sourceBatch = ! empty($parsed['source_batch_number'])
            ? Batch::where('batch_number', (int) $parsed['source_batch_number'])->first()
            : null;

        $data = [
            'batch_number' => $nextNumber,
            'platform' => $platform,
            'stage' => $stage,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $today->toDateString(),
            'stage_started_at' => $today->toDateString(),
            'actual_boxes' => $boxes,
            'source_batch_id' => $sourceBatch?->id,
            'notes' => $parsed['notes'] ?? null,
            'telegram_message_id' => $messageId,
            'created_by' => $user->id,
        ];

        if ($stage === Batch::STAGE_EGG_MICRO) {
            $data['expected_harvest_date'] = $today->copy()->addDays(85)->toDateString();
            $data['watering_dates'] = Batch::calculateDates('water', $today, 14, 1);
            $data['feeding_dates'] = Batch::calculateDates('feed', $today, 22, 2);
            $data['fertilization_dates'] = Batch::calculateDates('fertilize', $today, 2, 20);
        }

        $batch = Batch::create($data);
        $stageLabel = Batch::stageLabels()[$batch->stage] ?? $batch->stage;

        return "📦 <b>بچ پرورشی جدید ثبت شد</b>\n"
            . "🔢 <b>شماره بچ:</b> #{$batch->batch_number}\n"
            . "🧬 <b>مرحله:</b> {$stageLabel}\n"
            . '📥 <b>تعداد سینی:</b> ' . JalaliHelper::toPersianDigits($batch->actual_boxes);
    }

    private function handlePupation(
        User $user,
        string $platform,
        array $parsed,
        array $batchNumbers,
        Carbon $today,
        int $messageId
    ): string {
        $sourceNumber = $parsed['source_batch_number'] ?? ($batchNumbers[0] ?? null);
        $sourceBatch = $sourceNumber ? Batch::where('batch_number', (int) $sourceNumber)->first() : null;

        $newBatchNumber = (Batch::max('batch_number') ?? 0) + 1;
        $pupaGrams = (int) ($parsed['pupa_weight_grams'] ?? 0);
        $quality = in_array($parsed['pupa_quality'] ?? '', [Batch::PUPA_QUALITY_HIGH, Batch::PUPA_QUALITY_MEDIUM, Batch::PUPA_QUALITY_LOW], true)
            ? $parsed['pupa_quality']
            : Batch::PUPA_QUALITY_HIGH;

        $qualityLabel = match ($quality) {
            Batch::PUPA_QUALITY_HIGH => 'عالی',
            Batch::PUPA_QUALITY_MEDIUM => 'متوسط',
            default => 'ضعیف',
        };

        $boxes = max(1, (int) ($parsed['actual_boxes'] ?? 1));

        $pupaBatch = Batch::create([
            'batch_number' => $newBatchNumber,
            'platform' => $platform,
            'stage' => Batch::STAGE_PUPA,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $today->toDateString(),
            'stage_started_at' => $today->toDateString(),
            'actual_boxes' => $boxes,
            'source_batch_id' => $sourceBatch?->id,
            'pupa_weight_grams' => $pupaGrams > 0 ? $pupaGrams : null,
            'pupa_quality' => $quality,
            'notes' => $parsed['notes'] ?? null,
            'telegram_message_id' => $messageId,
            'created_by' => $user->id,
        ]);

        $weightText = $pupaGrams > 0 ? JalaliHelper::toPersianDigits($pupaGrams) . ' گرم' : 'ثبت‌نشده';

        return "🦋 <b>شفیره‌گیری ثبت شد (بچ #{$pupaBatch->batch_number})</b>\n"
            . "⚖️ <b>وزن شفیره:</b> {$weightText}\n"
            . "⭐ <b>کیفیت:</b> {$qualityLabel}\n"
            . '📥 <b>تعداد سینی:</b> ' . JalaliHelper::toPersianDigits($boxes);
    }

    private function handleSplit(
        User $user,
        string $platform,
        array $parsed,
        array $batchNumbers,
        Carbon $today,
        int $messageId
    ): string {
        $parentNumber = $parsed['source_batch_number'] ?? ($batchNumbers[0] ?? null);
        $parent = $parentNumber ? Batch::where('batch_number', (int) $parentNumber)->first() : null;

        if (! $parent) {
            return '⚠️ برای ثبت تقسیم تراکم، لطفاً شماره بچ مبدا را مشخص بفرمایید.';
        }

        $addedBoxes = max(1, (int) ($parsed['actual_boxes'] ?? 1));
        $newNumber = (Batch::max('batch_number') ?? 0) + 1;

        $child = Batch::create([
            'batch_number' => $newNumber,
            'platform' => $platform,
            'parent_batch_id' => $parent->id,
            'stage' => Batch::STAGE_LARVAE,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $parent->egg_date,
            'stage_started_at' => $today->toDateString(),
            'actual_boxes' => $addedBoxes,
            'expected_harvest_date' => $parent->expected_harvest_date,
            'notes' => $parsed['notes'] ?? "انشعاب تقسیم تراکم از بچ #{$parent->batch_number}",
            'telegram_message_id' => $messageId,
            'created_by' => $user->id,
        ]);

        return "🔀 <b>تقسیم تراکم ثبت شد</b>\n"
            . "از بچ #{$parent->batch_number} ← بچ جدید <b>#{$child->batch_number}</b> با "
            . JalaliHelper::toPersianDigits($addedBoxes) . ' سینی ایجاد شد.';
    }

    private function handleStageUpdate(array $parsed, array $batchNumbers, Carbon $today): string
    {
        $stage = $parsed['stage'] ?? null;

        if (empty($batchNumbers) || ! in_array($stage, [Batch::STAGE_EGG_MICRO, Batch::STAGE_LARVAE, Batch::STAGE_PUPA], true)) {
            return '⚠️ لطفاً شماره بچ و مرحله جدید (تخم و ریزلارو / لارو / شفیره) را مشخص بفرمایید.';
        }

        $batches = Batch::whereIn('batch_number', $batchNumbers)->get();
        if ($batches->isEmpty()) {
            return '⚠️ بچی با شماره اعلام‌شده پیدا نشد.';
        }

        foreach ($batches as $batch) {
            $updates = [
                'stage' => $stage,
                'stage_started_at' => $today->toDateString(),
            ];

            if (! empty($parsed['actual_boxes'])) {
                $updates['actual_boxes'] = (int) $parsed['actual_boxes'];
            }

            $batch->update($updates);
        }

        $stageLabel = Batch::stageLabels()[$stage] ?? $stage;
        $list = $batches->pluck('batch_number')->map(fn ($n) => "#{$n}")->implode('، ');

        return "🔄 <b>مرحله بچ(های) {$list} به «{$stageLabel}» تغییر یافت.</b>";
    }

    private function handleHarvest(array $parsed, array $batchNumbers): string
    {
        $targetNumber = $batchNumbers[0] ?? null;
        $batch = $targetNumber ? Batch::where('batch_number', $targetNumber)->first() : null;

        if (! $batch) {
            return '⚠️ لطفاً شماره بچ برداشت‌شده را ذکر بفرمایید.';
        }

        $larvaeKg = (float) ($parsed['harvested_larvae_kg'] ?? 0);
        $frassKg = (float) ($parsed['frass_kg'] ?? 0);

        $batch->update([
            'status' => Batch::STATUS_HARVESTED,
            'harvested_larvae_kg' => $larvaeKg > 0 ? $larvaeKg : $batch->harvested_larvae_kg,
            'frass_kg' => $frassKg > 0 ? $frassKg : $batch->frass_kg,
            'notes' => $parsed['notes'] ?? $batch->notes,
        ]);

        return "🎉 <b>برداشت بچ #{$batch->batch_number} ثبت شد</b>\n"
            . '🪱 لارو: ' . JalaliHelper::toPersianDigits($larvaeKg) . ' کیلوگرم | 🌱 فراس: ' . JalaliHelper::toPersianDigits($frassKg) . ' کیلوگرم';
    }

    private function handleRetireBatch(array $parsed, array $batchNumbers): string
    {
        if (empty($batchNumbers)) {
            return '⚠️ لطفاً شماره بچ مورد نظر برای خروج از چرخه را ذکر بفرمایید.';
        }

        $batches = Batch::whereIn('batch_number', $batchNumbers)->get();
        if ($batches->isEmpty()) {
            return '⚠️ بچی با شماره اعلام‌شده پیدا نشد.';
        }

        foreach ($batches as $batch) {
            $batch->update([
                'status' => Batch::STATUS_CULLED,
                'notes' => $parsed['notes'] ?? $batch->notes,
            ]);
        }

        $list = $batches->pluck('batch_number')->map(fn ($n) => "#{$n}")->implode('، ');

        return "🛑 <b>بچ(های) {$list} از چرخه تولید خارج شدند.</b>";
    }

    private function fleetUtilizationFooter(): string
    {
        $targetBreeders = (int) config('farm.breeding.target_breeder_boxes', 50);
        $activeBreeders = BreederTray::inUse()->count();
        $emptyBreeders = max(0, $targetBreeders - $activeBreeders);

        $totalCapacity = (int) config('farm.total_tray_capacity', 1600);
        $larvalTrays = (int) Batch::active()->where('stage', '!=', Batch::STAGE_BEETLE)->sum('actual_boxes');
        $usedTrays = $larvalTrays + $activeBreeders;
        $utilizationPct = $totalCapacity > 0 ? round(($usedTrays / $totalCapacity) * 100, 1) : 0;

        $breederStatus = $emptyBreeders > 0
            ? '⚠️ ' . JalaliHelper::toPersianDigits($emptyBreeders) . ' توری خالی'
            : '✅ تکمیل';

        return '📊 <b>وضعیت لحظه‌ای فارم:</b> ناوگان مولد '
            . JalaliHelper::toPersianDigits($activeBreeders) . '/' . JalaliHelper::toPersianDigits($targetBreeders) . " ({$breederStatus})"
            . ' | ظرفیت کل سالن ' . JalaliHelper::toPersianDigits($usedTrays) . '/' . JalaliHelper::toPersianDigits($totalCapacity)
            . ' (' . JalaliHelper::toPersianDigits($utilizationPct) . '%)';
    }
}
