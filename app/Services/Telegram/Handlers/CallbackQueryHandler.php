<?php

namespace App\Services\Telegram\Handlers;

use App\Models\Task;
use App\Models\User;
use App\Services\BreedingEngineService;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;

class CallbackQueryHandler
{
    public function __construct(
        private readonly BreedingEngineService $engine,
        private readonly MessengerService $messenger,
    ) {}

    public function handle(string $platform, array $callbackQuery): void
    {
        $callbackId = (string) ($callbackQuery['id'] ?? '');
        $externalUserId = (int) ($callbackQuery['from']['id'] ?? 0);
        $chatId = (int) ($callbackQuery['message']['chat']['id'] ?? 0);
        $messageId = (int) ($callbackQuery['message']['message_id'] ?? 0);
        $data = trim((string) ($callbackQuery['data'] ?? ''));

        if ($callbackId === '' || $externalUserId === 0 || $chatId === 0) {
            return;
        }

        $user = User::findByMessengerId($platform, $externalUserId);

        if (! $user || ! $user->isFarmMember()) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'دسترسی شما در سیستم ثبت نشده است.', true);

            return;
        }

        if (str_starts_with($data, 'task:done:')) {
            $code = substr($data, strlen('task:done:'));
            $this->completeTask($user, $platform, $callbackId, $chatId, $messageId, $code);

            return;
        }

        match ($data) {
            'farm:status' => $this->sendFarmStatus($user, $platform, $callbackId, $chatId, $messageId),
            'farm:my_tasks' => $this->sendMyTasks($user, $platform, $callbackId, $chatId, $messageId),
            'farm:climate' => $this->sendClimate($user, $platform, $callbackId, $chatId, $messageId),
            'farm:pupation' => $this->sendPupation($user, $platform, $callbackId, $chatId, $messageId),
            default => $this->messenger->answerCallbackQuery($platform, $callbackId, 'دستور نامعتبر است.'),
        };
    }

    private function sendFarmStatus(User $user, string $platform, string $callbackId, int $chatId, int $messageId): void
    {
        $snap = $this->engine->analyze();
        $cap = $snap['capacity'];
        $bf = $snap['breeder_fleet'];
        $fi = $snap['feed_and_inventory'];

        $runway = $fi['bran_runway_days'] !== null ? JalaliHelper::toPersianDigits($fi['bran_runway_days']) . ' روز' : '—';
        $mention = TelegramBotService::mentionTag($user);

        $text = implode("\n", [
            "📦 <b>استعلام لحظه‌ای وضعیت فارم</b> (درخواست: {$mention})",
            '🏭 <b>ظرفیت سالن:</b> ' . JalaliHelper::toPersianDigits($cap['used_trays']) . '/' . JalaliHelper::toPersianDigits($cap['total_capacity'])
            . ' سینی (' . JalaliHelper::toPersianDigits($cap['utilization_pct']) . '%)',
            '🪲 <b>ناوگان مولد:</b> ' . JalaliHelper::toPersianDigits($bf['active_boxes']) . '/' . JalaliHelper::toPersianDigits($bf['target_boxes'])
            . ' فعال | خالی: ' . JalaliHelper::toPersianDigits($bf['empty_boxes']) . ($bf['empty_boxes'] > 0 ? " ({$bf['formatted_empty_trays']})" : ''),
            "🥚 <b>تخم‌گیری سررسیدشده:</b> {$bf['formatted_due_trays']}",
            '🌾 <b>سبوس موثر:</b> ' . JalaliHelper::toPersianDigits($fi['effective_bran_stock_kg']) . " کیلو (Runway: {$runway})",
        ]);

        $this->messenger->answerCallbackQuery($platform, $callbackId, 'وضعیت لحظه‌ای دریافت شد ✅');
        $this->messenger->sendToPlatform($platform, $chatId, $text, $messageId);
    }

    private function sendMyTasks(User $user, string $platform, string $callbackId, int $chatId, int $messageId): void
    {
        $tasks = Task::open()
            ->where('assignee_id', $user->id)
            ->orderBy('deadline')
            ->limit(6)
            ->get();

        $mention = TelegramBotService::mentionTag($user);

        if ($tasks->isEmpty()) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'هیچ وظیفه بازی ندارید 🌟');
            $this->messenger->sendToPlatform($platform, $chatId, "🌟 {$mention}، در حال حاضر هیچ وظیفه بازی به نام شما ثبت نیست.", $messageId);

            return;
        }

        $lines = ["📋 <b>وظایف باز {$mention}:</b>"];
        $buttons = [];

        foreach ($tasks as $t) {
            $deadline = $t->deadline ? JalaliHelper::toJalaliDate($t->deadline) : 'بدون موعد';
            $lines[] = "• <code>{$t->code}</code> ({$deadline}): " . TelegramBotService::escape($t->description);
            $buttons[] = [[
                'text' => "✅ ثبت انجام {$t->code}",
                'callback_data' => "task:done:{$t->code}",
            ]];
        }

        $this->messenger->answerCallbackQuery($platform, $callbackId, 'لیست کارهای شما ارسال شد');
        $this->messenger->sendToPlatform(
            $platform,
            $chatId,
            implode("\n", $lines),
            $messageId,
            ['inline_keyboard' => $buttons]
        );
    }

    private function sendClimate(User $user, string $platform, string $callbackId, int $chatId, int $messageId): void
    {
        $cl = $this->engine->analyze()['climate'];
        $temp = $cl['avg_temp'] !== null ? JalaliHelper::toPersianDigits($cl['avg_temp']) . '°C' : 'ثبت‌نشده';
        $hum = $cl['avg_humidity'] !== null ? JalaliHelper::toPersianDigits($cl['avg_humidity']) . '%' : 'ثبت‌نشده';
        $mention = TelegramBotService::mentionTag($user);

        $lines = [
            "🌡 <b>گزارش اقلیم ۳ روزه سالن</b> (درخواست: {$mention})",
            "• میانگین دما: <b>{$temp}</b> (هدف: ۲۵ تا ۲۸)",
            "• میانگین رطوبت: <b>{$hum}</b> (هدف: ۵۵ تا ۶۵)",
        ];

        foreach ($cl['alerts'] as $alert) {
            $lines[] = '⚠️ ' . TelegramBotService::escape($alert);
        }

        $this->messenger->answerCallbackQuery($platform, $callbackId, 'گزارش اقلیم آماده شد');
        $this->messenger->sendToPlatform($platform, $chatId, implode("\n", $lines), $messageId);
    }

    private function sendPupation(User $user, string $platform, string $callbackId, int $chatId, int $messageId): void
    {
        $pp = $this->engine->analyze()['pupation_pipeline'];
        $mention = TelegramBotService::mentionTag($user);

        $candidates = ! empty($pp['candidate_larvae_batches'])
            ? implode('، ', array_map(
                fn (array $c) => "#{$c['batch_number']} (" . JalaliHelper::toPersianDigits($c['age_days']) . ' روز)',
                $pp['candidate_larvae_batches']
            ))
            : 'فعلاً بچی بالای ۷۵ روز نیست';

        $lines = [
            "🦋 <b>وضعیت زنجیره شفیره‌گیری (افق ۲۱ روزه)</b> — {$mention}",
            '• کل توری جایگزین موردنیاز: ' . JalaliHelper::toPersianDigits($pp['total_trays_needed']) . ' توری',
            '• شفیره فعال در حال تبدیل: ' . JalaliHelper::toPersianDigits($pp['active_pupa_grams']) . ' گرم (معادل ' . JalaliHelper::toPersianDigits($pp['pipeline_supply_trays']) . ' توری)',
            '• <b>کمبود خالص نیازمند شفیره‌گیری:</b> ' . JalaliHelper::toPersianDigits($pp['needed_pupa_kg']) . ' کیلوگرم (' . JalaliHelper::toPersianDigits($pp['net_deficit_trays']) . ' توری)',
            "• بچ‌های کاندید الک ۳mm: {$candidates}",
        ];

        $this->messenger->answerCallbackQuery($platform, $callbackId, 'پیش‌بینی شفیره‌گیری محاسبه شد');
        $this->messenger->sendToPlatform($platform, $chatId, implode("\n", $lines), $messageId);
    }

    private function completeTask(User $user, string $platform, string $callbackId, int $chatId, int $messageId, string $code): void
    {
        $task = Task::where('code', $code)->first();

        if (! $task) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, "وظیفه {$code} پیدا نشد.", true);

            return;
        }

        if ($task->status === Task::STATUS_COMPLETED) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, "وظیفه {$code} قبلاً تکمیل شده است ✅");

            return;
        }

        $now = JalaliHelper::now();
        $task->update([
            'status' => Task::STATUS_COMPLETED,
            'completed_by' => $user->id,
            'completed_at' => $now,
        ]);

        $mention = TelegramBotService::mentionTag($user);
        $this->messenger->answerCallbackQuery($platform, $callbackId, "✅ وظیفه {$code} ثبت انجام شد!");
        $this->messenger->sendToPlatform(
            $platform,
            $chatId,
            "🌟 خدا قوت {$mention}!\nوظیفه <code>{$code}</code> («" . TelegramBotService::escape($task->description) . '») با موفقیت تکمیل شد ✅',
            $messageId
        );
    }
}
