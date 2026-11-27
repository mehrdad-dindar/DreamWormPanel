<?php

namespace App\Services\Telegram\Handlers;

use App\Models\Task;
use App\Models\User;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;

class TaskCompleteHashtagHandler
{
    public function __construct(
        private readonly MessengerService $messenger,
    ) {}

    public function handle(User $user, string $platform, string $text, int $chatId, int $messageId): void
    {
        $name = $user->respectfulName();

        if (! $user->isFarmMember()) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، دسترسی ثبت تکمیل وظیفه برای حساب شما فعال نیست.",
                $messageId
            );

            return;
        }

        $normalized = strtoupper(JalaliHelper::toEnglishDigits($text));

        if (preg_match('/\b(?:TB|T)-\d+\b/', $normalized, $matches) !== 1) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، لطفاً کد وظیفه را همراه با هشتگ ارسال بفرمایید؛ مثلاً:\n<code>#انجام T-12345</code> یا <code>#انجام TB-123</code>",
                $messageId
            );

            return;
        }

        $code = $matches[0];
        $task = Task::where('code', $code)->first();

        if (! $task) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، وظیفه‌ای با کد <code>{$code}</code> در سیستم پیدا نشد 🙏",
                $messageId
            );

            return;
        }

        if ($task->status === Task::STATUS_COMPLETED) {
            $doneAt = $task->completed_at ? JalaliHelper::toJalaliDateTime($task->completed_at) : 'قبلاً';
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، وظیفه <code>{$code}</code> پیش‌تر در تاریخ {$doneAt} تکمیل شده است ✅",
                $messageId
            );

            return;
        }

        $now = JalaliHelper::now();

        $task->update([
            'status' => Task::STATUS_COMPLETED,
            'completed_by' => $user->id,
            'completed_at' => $now,
            'completion_telegram_message_id' => $messageId,
        ]);

        $doneJalali = JalaliHelper::toJalaliDateTime($now);

        $reply = '🌟 خدا قوت <b>' . TelegramBotService::escape($name) . " عزیز</b>!\n"
            . "وظیفه <code>{$code}</code> («" . TelegramBotService::escape($task->description) . "») با موفقیت در تاریخ {$doneJalali} ثبت انجام شد ✅";

        $this->messenger->replyAndMirror($platform, $chatId, $messageId, $reply);
    }
}
