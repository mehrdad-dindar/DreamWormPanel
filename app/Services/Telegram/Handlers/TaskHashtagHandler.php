<?php

namespace App\Services\Telegram\Handlers;

use App\Models\Task;
use App\Models\TelegramUpdate;
use App\Models\User;
use App\Services\ChatMemoryService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Carbon\Carbon;

class TaskHashtagHandler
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

        if (! $user->canAssignTasks()) {
            $msg = "{$name} عزیز، تعریف و ابلاغ #وظیفه فقط توسط مدیر اجرایی (سرپرست) انجام می‌شود 🙏";
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $msg, false);

            return 'failed';
        }

        $prefix = $platform === MessengerService::PLATFORM_BALE ? 'TB' : 'T';
        $code = "{$prefix}-{$messageId}";

        $task = Task::firstOrCreate(
            [
                'platform' => $platform,
                'telegram_message_id' => $messageId,
            ],
            [
                'code' => $code,
                'task_type' => Task::TYPE_DAILY,
                'assigned_by' => $user->id,
                'accountable_id' => $user->id,
                'description' => $text,
                'status' => Task::STATUS_PENDING,
                'ai_status' => 'pending',
            ]
        );

        if ($task->ai_status === 'completed') {
            return 'completed';
        }

        $systemPrompt = <<<'PROMPT'
You are a Persian task parser for a mealworm farm team consisting of: "مهرداد", "کسرا", "یوسف".
Extract task details into STRICT JSON only.
Rules:
- assignee: executor name (مجری) mapped strictly to one of ["مهرداد", "کسرا", "یوسف"], or null if unspecified.
- accountable: planner/responsible person (مسئول/ناظر) if different from assignee, mapped to ["مهرداد", "کسرا", "یوسف"], else null.
- task_type: one of "periodic" (کار دوره‌ای مثل تخم‌گیری، کودگیری، الک، خرید سبوس), "daily" (کار روزانه مثل خوراک‌دهی، دما، نظافت), "project" (کار پروژه‌ای مثل سایت، تجهیزات، کانال فروش). Default "daily".
- description: clear Persian task description without the hashtag.
- deadline_text: raw date/day keyword if mentioned (e.g. "امروز", "فردا", "پس‌فردا", "شنبه", "1405/09/15"), else null. Do NOT calculate dates yourself.

JSON format:
{"assignee":null,"accountable":null,"task_type":"daily","description":"","deadline_text":null}
PROMPT;

        $parsed = $this->ai->extractJson($systemPrompt, $text);

        if ($parsed === null) {
            if ($this->ai->isRetryableError() && $updateRecord !== null) {
                return 'retry';
            }

            $task->update(['ai_status' => 'failed']);
            $errMsg = $this->ai->buildUserFriendlyErrorMessage(
                $name,
                "{$name} عزیز، شرح وظیفه یا مسئول آن واضح نبود 🙏 لطفاً مجدداً با ذکر مجری و شرح کار ارسال بفرمایید.",
                $user->canAssignTasks()
            );
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $errMsg, false);

            return 'failed';
        }

        if (trim((string) ($parsed['description'] ?? '')) === '') {
            $task->delete();
            $this->messenger->editOrReplyAndMirror(
                $platform,
                $chatId,
                $messageId,
                $botReplyId,
                "{$name} عزیز، شرح وظیفه خالی بود 🙏 لطفاً شرح کار را بنویسید.",
                false
            );

            return 'failed';
        }

        $assigneeUser = $this->resolveTeamMember($parsed['assignee'] ?? null);
        $accountableUser = $this->resolveTeamMember($parsed['accountable'] ?? null) ?? $user;

        $taskType = in_array($parsed['task_type'] ?? '', [Task::TYPE_PERIODIC, Task::TYPE_DAILY, Task::TYPE_PROJECT], true)
            ? $parsed['task_type']
            : Task::TYPE_DAILY;

        $deadline = $this->resolveDeadlineDeterministically($parsed['deadline_text'] ?? null);

        $task->update([
            'task_type' => $taskType,
            'accountable_id' => $accountableUser->id,
            'assignee_id' => $assigneeUser?->id,
            'assignee_name' => $assigneeUser?->respectfulName() ?? ($parsed['assignee'] ?? null),
            'description' => trim((string) $parsed['description']),
            'deadline' => $deadline?->toDateString(),
            'ai_status' => 'completed',
        ]);

        $assigneeLabel = $assigneeUser
            ? TelegramBotService::mentionTag($assigneeUser)
            : TelegramBotService::escape(($task->assignee_name ?: 'تعیین‌نشده') . ' عزیز');
        $accountableLabel = TelegramBotService::mentionTag($accountableUser, $accountableUser->respectfulName());
        $typeLabel = Task::typeLabels()[$taskType] ?? 'روزانه';
        $deadlineLabel = $deadline ? JalaliHelper::toJalaliDate($deadline) : 'تعیین‌نشده';

        $reply = implode("\n", [
            '📌 <b>وظیفه جدید ثبت شد</b>',
            "🆔 <b>کد پیگیری:</b> <code>{$code}</code>",
            '🗂 <b>نوع کار:</b> ' . TelegramBotService::escape($typeLabel),
            "👤 <b>مجری:</b> {$assigneeLabel}",
            "🧭 <b>مسئول پیگیری:</b> {$accountableLabel}",
            '📅 <b>موعد:</b> ' . TelegramBotService::escape($deadlineLabel),
            '📝 <b>شرح:</b> ' . TelegramBotService::escape($task->description),
            '',
            "<i>برای ثبت انجام، کافیست پیام دهید:</i> <code>#انجام {$code}</code>",
        ]);

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    [
                        'text' => "✅ ثبت انجام {$code}",
                        'callback_data' => "task:done:{$code}",
                    ],
                ],
            ],
        ];

        $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $reply, true, $replyMarkup);
        $this->memory->rememberTurn($platform, $externalUserId, $user, '#وظیفه', $text, strip_tags($reply));

        return 'completed';
    }

    private function resolveTeamMember(?string $name): ?User
    {
        if (blank($name)) {
            return null;
        }

        $clean = trim($name);

        return User::query()
            ->where('persian_name', $clean)
            ->orWhere('name', $clean)
            ->first();
    }

    private function resolveDeadlineDeterministically(?string $deadlineText): ?Carbon
    {
        if (blank($deadlineText)) {
            return null;
        }

        $normalized = JalaliHelper::toEnglishDigits(trim($deadlineText));
        $today = JalaliHelper::today();

        if (str_contains($normalized, 'امروز')) {
            return $today;
        }
        if (str_contains($normalized, 'پس‌فردا') || str_contains($normalized, 'پس فردا')) {
            return $today->copy()->addDays(2);
        }
        if (str_contains($normalized, 'فردا')) {
            return $today->copy()->addDay();
        }

        $weekdayMap = [
            'شنبه' => Carbon::SATURDAY,
            'یکشنبه' => Carbon::SUNDAY,
            'دوشنبه' => Carbon::MONDAY,
            'سه‌شنبه' => Carbon::TUESDAY,
            'سه شنبه' => Carbon::TUESDAY,
            'چهارشنبه' => Carbon::WEDNESDAY,
            'پنجشنبه' => Carbon::THURSDAY,
            'پنج‌شنبه' => Carbon::THURSDAY,
            'جمعه' => Carbon::FRIDAY,
        ];

        foreach ($weekdayMap as $persianDay => $carbonDay) {
            if (str_contains($normalized, $persianDay)) {
                return $today->copy()->next($carbonDay);
            }
        }

        return JalaliHelper::parseDate($normalized);
    }
}
