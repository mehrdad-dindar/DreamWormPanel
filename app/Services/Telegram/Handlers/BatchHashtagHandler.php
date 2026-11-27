<?php

namespace App\Services\Telegram\Handlers;

use App\Models\Batch;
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

    public function handle(User $user, string $platform, int $externalUserId, string $text, int $chatId, int $messageId): void
    {
        $name = $user->respectfulName();

        if (! $user->canManageBatches()) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، ثبت و ویرایش دسته‌های تولید (#بچ) برای مدیر اجرایی و تیم تولید فعال است.",
                $messageId
            );

            return;
        }

        if (Batch::where('platform', $platform)->where('telegram_message_id', $messageId)->exists()) {
            return;
        }

        $systemPrompt = <<<'PROMPT'
You are a Persian batch lifecycle parser for an industrial Mealworm farm (200m2, 1600 trays total, 50 steady-state 40x60cm breeder boxes).
Extract the batch command into STRICT JSON only.

Actions:
- "create": register a new batch (egg_micro, beetle, larvae, or pupa)
- "egg_harvest": log an egg harvest from breeder beetle batch (5-day cycle; increments egg_harvest_count)
- "breeder_sort": log live/dead separation (زنده‌مرده‌گیری) on breeder batch after cycle 8 and set 400g density
- "retire": retire/cull a batch (e.g. breeders after cycle 11)
- "pupation": log pupae collection (شفیره‌گیری) with weight in grams and quality ("high", "medium", "low")
- "split": split dense larvae batch into more trays (days 45-48)
- "update_stage": transition batch stage (egg_micro -> larvae -> pupa -> beetle)
- "harvest": log commercial harvest (larvae kg / frass kg)

Fields:
- action: one of the above, default "create"
- batch_number: integer if specified, else null
- source_batch_number: integer if a parent/source batch is referenced, else null
- stage: one of "beetle", "egg_micro", "larvae", "pupa", else null
- actual_boxes: integer count of boxes/trays if mentioned, else null
- grams_per_box: integer (300 or 400 for beetles) if mentioned, else null
- pupa_weight_grams: integer weight of pupae in grams (convert kg to grams if given in kg), else null
- pupa_quality: "high", "medium", or "low", else null
- harvested_larvae_kg: float if mentioned, else null
- frass_kg: float if mentioned, else null
- notes: short clean Persian summary, else null

JSON format:
{"action":"create","batch_number":null,"source_batch_number":null,"stage":null,"actual_boxes":null,"grams_per_box":null,"pupa_weight_grams":null,"pupa_quality":null,"harvested_larvae_kg":null,"frass_kg":null,"notes":null}
PROMPT;

        $parsed = $this->ai->extractJson($systemPrompt, $text);

        if ($parsed === null) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، پیام #بچ قابل تشخیص نبود 🙏 لطفاً شماره بچ، مرحله یا تعداد باکس را واضح‌تر بفرمایید.",
                $messageId
            );

            return;
        }

        $action = $parsed['action'] ?? 'create';
        $today = JalaliHelper::today();
        $todayStr = $today->toDateString();

        $reply = match ($action) {
            'egg_harvest' => $this->handleEggHarvest($user, $platform, $parsed, $today, $messageId),
            'breeder_sort' => $this->handleBreederSort($parsed),
            'retire' => $this->handleRetire($parsed),
            'pupation' => $this->handlePupation($user, $platform, $parsed, $today, $messageId),
            'split' => $this->handleSplit($user, $platform, $parsed, $today, $messageId),
            'update_stage' => $this->handleStageUpdate($parsed, $today),
            'harvest' => $this->handleHarvest($parsed),
            default => $this->handleCreate($user, $platform, $parsed, $today, $messageId, $todayStr),
        };

        $reply .= "\n\n" . $this->fleetUtilizationFooter();

        $this->messenger->replyAndMirror($platform, $chatId, $messageId, $reply);

        $this->memory->rememberTurn($platform, $externalUserId, $user, '#بچ', $text, strip_tags($reply));
    }

    private function handleCreate(User $user, string $platform, array $parsed, Carbon $today, int $messageId, string $todayStr): string
    {
        $nextNumber = (int) ($parsed['batch_number'] ?? ((Batch::max('batch_number') ?? 0) + 1));
        $stage = in_array($parsed['stage'] ?? '', [Batch::STAGE_BEETLE, Batch::STAGE_EGG_MICRO, Batch::STAGE_LARVAE, Batch::STAGE_PUPA], true)
            ? $parsed['stage']
            : Batch::STAGE_EGG_MICRO;

        $boxes = max(0, (int) ($parsed['actual_boxes'] ?? 0));
        $sourceBatch = ! empty($parsed['source_batch_number'])
            ? Batch::where('batch_number', (int) $parsed['source_batch_number'])->first()
            : null;

        $data = [
            'batch_number' => $nextNumber,
            'platform' => $platform,
            'stage' => $stage,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $todayStr,
            'stage_started_at' => $todayStr,
            'actual_boxes' => $boxes,
            'source_batch_id' => $sourceBatch?->id,
            'notes' => $parsed['notes'] ?? null,
            'telegram_message_id' => $messageId,
            'created_by' => $user->id,
        ];

        if ($stage === Batch::STAGE_EGG_MICRO) {
            $data['expected_harvest_date'] = $today->copy()->addDays(70)->toDateString();
            $data['watering_dates'] = Batch::calculateDates('water', $today, 14, 1);
            $data['feeding_dates'] = Batch::calculateDates('feed', $today, 22, 2);
            $data['fertilization_dates'] = Batch::calculateDates('fertilize', $today, 2, 20);
        } elseif ($stage === Batch::STAGE_BEETLE) {
            $interval = (int) config('farm.breeding.egg_harvest_interval_days', 5);
            $data['egg_harvest_count'] = 0;
            $data['grams_per_box'] = (int) ($parsed['grams_per_box'] ?? config('farm.breeding.breeder_box_grams_standard', 300));
            $data['next_egg_harvest_at'] = $today->copy()->addDays($interval)->toDateString();
        }

        $batch = Batch::updateOrCreate(['batch_number' => $nextNumber], $data);
        $stageLabel = Batch::stageLabels()[$batch->stage] ?? $batch->stage;

        return "📦 <b>دسته جدید ثبت شد</b>\n"
            . "🔢 <b>شماره بچ:</b> #{$batch->batch_number}\n"
            . "🧬 <b>مرحله:</b> {$stageLabel}\n"
            . '📥 <b>تعداد باکس/سینی:</b> ' . JalaliHelper::toPersianDigits($batch->actual_boxes);
    }

    private function handleEggHarvest(User $user, string $platform, array $parsed, Carbon $today, int $messageId): string
    {
        $batch = ! empty($parsed['batch_number'])
            ? Batch::where('batch_number', (int) $parsed['batch_number'])->first()
            : Batch::active()->breeders()->orderBy('next_egg_harvest_at')->first();

        if (! $batch) {
            return '⚠️ بچ سوسک مولد فعالی برای ثبت تخم‌گیری پیدا نشد. لطفاً شماره بچ را مشخص بفرمایید.';
        }

        $interval = (int) config('farm.breeding.egg_harvest_interval_days', 5);
        $sortCycle = (int) config('farm.breeding.breeder_sort_after_cycle', 8);
        $retireCycle = (int) config('farm.breeding.breeder_retire_after_cycle', 11);

        $newCount = $batch->egg_harvest_count + 1;

        $batch->update([
            'egg_harvest_count' => $newCount,
            'last_egg_harvest_at' => $today->toDateString(),
            'next_egg_harvest_at' => $newCount >= $retireCycle ? null : $today->copy()->addDays($interval)->toDateString(),
            'notes' => $parsed['notes'] ?? $batch->notes,
        ]);

        $msg = "🥚 <b>تخم‌گیری بچ مولد #{$batch->batch_number} ثبت شد</b>\n"
            . '🔄 <b>تخم‌ریزی شماره:</b> ' . JalaliHelper::toPersianDigits($newCount) . " از ۱۱\n"
            . '📅 <b>تخم‌گیری بعدی:</b> ' . ($batch->next_egg_harvest_at ? JalaliHelper::toJalaliDate($batch->next_egg_harvest_at) : 'ندارد (پایان دوره)');

        if ($newCount === $sortCycle) {
            $msg .= "\n\n🚨 <b>هشدار حیاتی سیکل ۸:</b> این دسته به پایان تخم‌ریزی هشتم رسید! لطفاً <b>زنده‌مرده‌گیری</b> انجام شود و سوسک‌های زنده به صورت <b>۴۰۰ گرمی</b> در توری بستر ریخته شوند.";
        } elseif ($newCount >= $retireCycle) {
            $msg .= "\n\n🛑 <b>هشدار خروج از چرخه (سیکل ۱۱):</b> دوره بهره‌وری این بچ به پایان رسید و باید از ناوگان مولد خارج شود.";
        }

        if (! empty($parsed['actual_boxes']) && (int) $parsed['actual_boxes'] > 0) {
            $newBatchNumber = (Batch::max('batch_number') ?? 0) + 1;
            $eggBoxes = (int) $parsed['actual_boxes'];
            Batch::create([
                'batch_number' => $newBatchNumber,
                'platform' => $platform,
                'stage' => Batch::STAGE_EGG_MICRO,
                'status' => Batch::STATUS_ACTIVE,
                'egg_date' => $today->toDateString(),
                'stage_started_at' => $today->toDateString(),
                'actual_boxes' => $eggBoxes,
                'source_batch_id' => $batch->id,
                'expected_harvest_date' => $today->copy()->addDays(70)->toDateString(),
                'watering_dates' => Batch::calculateDates('water', $today, 14, 1),
                'feeding_dates' => Batch::calculateDates('feed', $today, 22, 2),
                'fertilization_dates' => Batch::calculateDates('fertilize', $today, 2, 20),
                'telegram_message_id' => $messageId,
                'created_by' => $user->id,
            ]);
            $msg .= "\n🌱 بچ تخم و ریزلارو جدید <b>#{$newBatchNumber}</b> با " . JalaliHelper::toPersianDigits($eggBoxes) . ' سینی ثبت شد.';
        }

        return $msg;
    }

    private function handleBreederSort(array $parsed): string
    {
        $batch = ! empty($parsed['batch_number'])
            ? Batch::where('batch_number', (int) $parsed['batch_number'])->first()
            : null;

        if (! $batch) {
            return '⚠️ برای ثبت زنده‌مرده‌گیری و تجمیع ۴۰۰ گرمی، لطفاً شماره بچ مولد را ذکر بفرمایید.';
        }

        $remainingBoxes = (int) ($parsed['actual_boxes'] ?? $batch->actual_boxes);
        $gramsPerBox = (int) ($parsed['grams_per_box'] ?? config('farm.breeding.breeder_box_grams_late', 400));

        $batch->update([
            'actual_boxes' => $remainingBoxes,
            'grams_per_box' => $gramsPerBox,
            'notes' => $parsed['notes'] ?? $batch->notes,
        ]);

        return "✅ <b>زنده‌مرده‌گیری بچ #{$batch->batch_number} ثبت شد</b>\n"
            . '📦 <b>باکس‌های باقی‌مانده:</b> ' . JalaliHelper::toPersianDigits($remainingBoxes) . " باکس ({$gramsPerBox} گرمی)";
    }

    private function handleRetire(array $parsed): string
    {
        $batch = ! empty($parsed['batch_number'])
            ? Batch::where('batch_number', (int) $parsed['batch_number'])->first()
            : null;

        if (! $batch) {
            return '⚠️ لطفاً شماره بچ مورد نظر برای خروج از چرخه را ذکر بفرمایید.';
        }

        $batch->update([
            'status' => Batch::STATUS_CULLED,
            'notes' => $parsed['notes'] ?? $batch->notes,
        ]);

        return "🛑 <b>بچ #{$batch->batch_number} از چرخه تولید خارج شد.</b>";
    }

    private function handlePupation(User $user, string $platform, array $parsed, Carbon $today, int $messageId): string
    {
        $sourceBatch = ! empty($parsed['source_batch_number'] ?? $parsed['batch_number'])
            ? Batch::where('batch_number', (int) ($parsed['source_batch_number'] ?? $parsed['batch_number']))->first()
            : null;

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

    private function handleSplit(User $user, string $platform, array $parsed, Carbon $today, int $messageId): string
    {
        $parent = ! empty($parsed['source_batch_number'] ?? $parsed['batch_number'])
            ? Batch::where('batch_number', (int) ($parsed['source_batch_number'] ?? $parsed['batch_number']))->first()
            : null;

        if (! $parent) {
            return '⚠️ برای ثبت تقسیم تراکم، لطفاً شماره بچ مبدا را مشخص بفرمایید.';
        }

        $addedBoxes = max(1, (int) ($parsed['actual_boxes'] ?? 1));
        $newNumber = (Batch::max('batch_number') ?? 0) + 1;

        $child = Batch::create([
            'batch_number' => $newNumber,
            'platform' => $platform,
            'parent_batch_id' => $parent->id,
            'stage' => $parent->stage,
            'status' => Batch::STATUS_ACTIVE,
            'egg_date' => $parent->egg_date,
            'stage_started_at' => $parent->stage_started_at ?? $today->toDateString(),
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

    private function handleStageUpdate(array $parsed, Carbon $today): string
    {
        $batch = ! empty($parsed['batch_number'])
            ? Batch::where('batch_number', (int) $parsed['batch_number'])->first()
            : null;

        $stage = $parsed['stage'] ?? null;

        if (! $batch || ! in_array($stage, [Batch::STAGE_BEETLE, Batch::STAGE_EGG_MICRO, Batch::STAGE_LARVAE, Batch::STAGE_PUPA], true)) {
            return '⚠️ لطفاً شماره بچ و مرحله جدید (تخم و ریزلارو / لارو / شفیره / سوسک مولد) را مشخص بفرمایید.';
        }

        $updates = [
            'stage' => $stage,
            'stage_started_at' => $today->toDateString(),
        ];

        if (! empty($parsed['actual_boxes'])) {
            $updates['actual_boxes'] = (int) $parsed['actual_boxes'];
        }
        if ($stage === Batch::STAGE_BEETLE) {
            $interval = (int) config('farm.breeding.egg_harvest_interval_days', 5);
            $updates['egg_harvest_count'] = 0;
            $updates['grams_per_box'] = (int) ($parsed['grams_per_box'] ?? config('farm.breeding.breeder_box_grams_standard', 300));
            $updates['next_egg_harvest_at'] = $today->copy()->addDays($interval)->toDateString();
        }

        $batch->update($updates);
        $stageLabel = Batch::stageLabels()[$stage] ?? $stage;

        return "🔄 <b>مرحله بچ #{$batch->batch_number} به «{$stageLabel}» تغییر یافت.</b>";
    }

    private function handleHarvest(array $parsed): string
    {
        $batch = ! empty($parsed['batch_number'])
            ? Batch::where('batch_number', (int) $parsed['batch_number'])->first()
            : null;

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

    private function fleetUtilizationFooter(): string
    {
        $targetBreeders = (int) config('farm.breeding.target_breeder_boxes', 50);
        $activeBreeders = (int) Batch::active()->breeders()->sum('actual_boxes');

        $totalCapacity = (int) config('farm.total_tray_capacity', 1600);
        $usedTrays = (int) Batch::active()->sum('actual_boxes');
        $utilizationPct = $totalCapacity > 0 ? round(($usedTrays / $totalCapacity) * 100, 1) : 0;

        $breederStatus = $activeBreeders < $targetBreeders
            ? '⚠️ کمبود ' . JalaliHelper::toPersianDigits($targetBreeders - $activeBreeders) . ' باکس تا سقف ۵۰'
            : '✅ در سقف هدف';

        return '📊 <b>وضعیت لحظه‌ای فارم:</b> ناوگان مولد '
            . JalaliHelper::toPersianDigits($activeBreeders) . '/' . JalaliHelper::toPersianDigits($targetBreeders) . " باکس ({$breederStatus})"
            . ' | ظرفیت سینی ' . JalaliHelper::toPersianDigits($usedTrays) . '/' . JalaliHelper::toPersianDigits($totalCapacity)
            . ' (' . JalaliHelper::toPersianDigits($utilizationPct) . '%)';
    }
}
