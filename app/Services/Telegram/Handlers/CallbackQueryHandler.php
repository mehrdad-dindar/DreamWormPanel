<?php

namespace App\Services\Telegram\Handlers;

use App\Models\BankSmsLog;
use App\Models\InventoryMovement;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BankSmsService;
use App\Services\BreedingEngineService;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Illuminate\Support\Facades\Cache;

class CallbackQueryHandler
{
    public function __construct(
        private readonly BreedingEngineService $engine,
        private readonly MessengerService $messenger,
        private readonly BankSmsService $bankSms,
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
            $this->completeTask($user, $platform, $callbackId, $chatId, $messageId, substr($data, strlen('task:done:')));

            return;
        }

        if (str_starts_with($data, 'tx:type:')) {
            $parts = explode(':', $data);
            if (count($parts) === 4) {
                $this->reclassifyTransaction($user, $platform, $callbackId, $chatId, $messageId, (int) $parts[2], $parts[3]);

                return;
            }
        }

        if (str_starts_with($data, 'tx:cat:')) {
            $parts = explode(':', $data);
            if (count($parts) === 4) {
                $this->categorizeBankSmsTransaction($user, $platform, $callbackId, $chatId, $messageId, (int) $parts[2], $parts[3]);

                return;
            }
        }

        if (str_starts_with($data, 'tx:note:')) {
            $txId = (int) substr($data, strlen('tx:note:'));
            $this->promptForTransactionNote($user, $platform, $externalUserId, $callbackId, $chatId, $messageId, $txId);

            return;
        }

        if (str_starts_with($data, 'tx:merge:')) {
            $parts = explode(':', $data);
            if (count($parts) === 4) {
                $this->mergeBankSmsTransaction($user, $platform, $callbackId, $chatId, $messageId, (int) $parts[2], (int) $parts[3]);

                return;
            }
        }

        if (str_starts_with($data, 'tx:delete:')) {
            $txId = (int) substr($data, strlen('tx:delete:'));
            $this->deleteTransaction($user, $platform, $callbackId, $chatId, $messageId, $txId);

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

    private function categorizeBankSmsTransaction(
        User $user,
        string $platform,
        string $callbackId,
        int $chatId,
        int $messageId,
        int $transactionId,
        string $slug
    ): void {
        if (! $user->canManageBankSmsCallbacks()) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'فقط مدیران و شرکا مجاز به دسته‌بندی پیامک بانکی هستند.', true);

            return;
        }

        $mapping = BankSmsService::SLUG_MAP[$slug] ?? null;
        $transaction = Transaction::with(['user', 'bankSmsLog.bankAccount'])->find($transactionId);

        if (! $transaction || ! $mapping) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'تراکنش یا دسته‌بندی پیدا نشد.', true);

            return;
        }

        $transaction->update([
            'type' => $mapping['type'],
            'category' => $mapping['category'],
        ]);

        $footer = "\n\n🏷 <i>دسته‌بندی به «"
            . TelegramBotService::escape($mapping['category'])
            . '» توسط '
            . TelegramBotService::escape($user->respectfulName())
            . ' بروزرسانی شد</i>';

        $this->messenger->answerCallbackQuery($platform, $callbackId, "دسته‌بندی «{$mapping['category']}» ثبت شد ✅");

        $freshTx = $transaction->fresh(['user', 'bankSmsLog.bankAccount']);
        if ($freshTx?->bankSmsLog) {
            $this->bankSms->syncCardAcrossPlatforms($freshTx, $footer);

            return;
        }

        $card = FinanceHashtagHandler::formatTransactionCard($freshTx, $freshTx->user?->respectfulName() ?? $user->respectfulName());
        $this->messenger->editMessage($platform, $chatId, $messageId, $card . $footer, FinanceHashtagHandler::buildCorrectionKeyboard($transactionId));
    }

    private function promptForTransactionNote(
        User $user,
        string $platform,
        int $externalUserId,
        string $callbackId,
        int $chatId,
        int $messageId,
        int $transactionId
    ): void {
        if (! $user->canManageBankSmsCallbacks()) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'دسترسی ثبت توضیح برای شما فعال نیست.', true);

            return;
        }

        $transaction = Transaction::find($transactionId);
        if (! $transaction) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'این تراکنش پیدا نشد.', true);

            return;
        }

        $mention = TelegramBotService::mentionTag($user);
        $amountText = JalaliHelper::formatToman((int) $transaction->amount);

        $promptText = "✏️ {$mention}، لطفاً <b>توضیح</b> مربوط به تراکنش <code>#{$transaction->id}</code> ({$amountText}) را در پاسخ (Reply) به همین پیام ارسال بفرمایید:";

        $replyMarkup = $platform === MessengerService::PLATFORM_TELEGRAM
            ? ['force_reply' => true, 'selective' => true]
            : null;

        $this->messenger->answerCallbackQuery($platform, $callbackId, 'لطفاً توضیح را ارسال بفرمایید ✏️');
        $sent = $this->messenger->sendToPlatform($platform, $chatId, $promptText, $messageId, $replyMarkup);
        $promptMessageId = MessengerService::extractSentMessageId($sent);

        $context = [
            'tx_id' => $transaction->id,
            'card_message_id' => $messageId,
            'prompt_message_id' => $promptMessageId,
            'user_id' => $user->id,
        ];

        $ttl = now()->addMinutes(20);
        if ($promptMessageId !== null) {
            Cache::put("tx_note_prompt:{$platform}:{$chatId}:{$promptMessageId}", $context, $ttl);
        }
        Cache::put("tx_note_user:{$platform}:{$chatId}:{$externalUserId}", $context, $ttl);
    }

    public function handleNoteReply(
        User $user,
        string $platform,
        int $externalUserId,
        int $chatId,
        int $messageId,
        ?int $replyToMessageId,
        string $text
    ): void {
        $promptKey = $replyToMessageId
            ? "tx_note_prompt:{$platform}:{$chatId}:{$replyToMessageId}"
            : null;
        $userKey = "tx_note_user:{$platform}:{$chatId}:{$externalUserId}";

        $context = ($promptKey ? Cache::get($promptKey) : null) ?? Cache::get($userKey);

        if (! is_array($context) || empty($context['tx_id'])) {
            return;
        }

        if ($promptKey) {
            Cache::forget($promptKey);
        }
        if (! empty($context['prompt_message_id'])) {
            Cache::forget("tx_note_prompt:{$platform}:{$chatId}:{$context['prompt_message_id']}");
        }
        Cache::forget($userKey);

        $transaction = Transaction::with(['user', 'bankSmsLog.bankAccount'])->find((int) $context['tx_id']);
        if (! $transaction) {
            $this->messenger->sendToPlatform($platform, $chatId, '⚠️ تراکنش مورد نظر دیگر در سیستم وجود ندارد.', $messageId);

            return;
        }

        $cleanNote = trim($text);
        if ($cleanNote === '') {
            return;
        }

        $transaction->update([
            'description' => $cleanNote,
        ]);

        $footer = "\n\n✏️ <i>توضیح توسط " . TelegramBotService::escape($user->respectfulName()) . ' ثبت شد ✅</i>';
        $freshTx = $transaction->fresh(['user', 'bankSmsLog.bankAccount']);

        if ($freshTx?->bankSmsLog) {
            $this->bankSms->syncCardAcrossPlatforms($freshTx, $footer);
        } elseif (! empty($context['card_message_id'])) {
            $card = FinanceHashtagHandler::formatTransactionCard($freshTx, $freshTx->user?->respectfulName() ?? $user->respectfulName());
            $this->messenger->editMessage(
                $platform,
                $chatId,
                (int) $context['card_message_id'],
                $card . $footer,
                FinanceHashtagHandler::buildCorrectionKeyboard($freshTx->id)
            );
        }

        $this->messenger->sendToPlatform(
            $platform,
            $chatId,
            "✅ توضیح تراکنش <code>#{$transaction->id}</code> ثبت و در تلگرام، بله و پنل بروزرسانی شد.",
            $messageId
        );
    }

    private function mergeBankSmsTransaction(
        User $user,
        string $platform,
        string $callbackId,
        int $chatId,
        int $messageId,
        int $bankTxId,
        int $existingTxId
    ): void {
        if (! $user->canManageBankSmsCallbacks()) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'فقط مدیران و شرکا مجاز به ادغام تراکنش هستند.', true);

            return;
        }

        $bankTx = Transaction::with('bankSmsLog')->find($bankTxId);
        $existingTx = Transaction::find($existingTxId);

        if (! $bankTx || ! $existingTx) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'یکی از تراکنش‌ها یافت نشد یا قبلاً ادغام/حذف شده است.', true);

            return;
        }

        $log = $bankTx->bankSmsLog;
        $amountText = JalaliHelper::formatToman((int) $existingTx->amount);
        $this->bankSms->mergeWithExisting($bankTx, $existingTx, $user);

        $mention = TelegramBotService::mentionTag($user);
        $mergedText = "🔗 <b>تطبیق و ادغام موفق</b>\n"
            . "پیامک بانکی با تراکنش موجود <code>#{$existingTx->id}</code> ({$amountText} - «"
            . TelegramBotService::escape((string) $existingTx->category)
            . "») ادغام شد و رکورد تکراری <code>#{$bankTxId}</code> توسط {$mention} حذف گردید ✅";

        $this->messenger->answerCallbackQuery($platform, $callbackId, "با تراکنش #{$existingTx->id} ادغام شد ✅");

        if ($log?->telegram_chat_id && $log->telegram_message_id) {
            app(TelegramBotService::class)->editMessageText($log->telegram_chat_id, $log->telegram_message_id, $mergedText, 'HTML', ['inline_keyboard' => []]);
        }
        if ($log?->bale_chat_id && $log->bale_message_id) {
            app(\App\Services\BaleBotService::class)->editMessageText($log->bale_chat_id, $log->bale_message_id, $mergedText, ['inline_keyboard' => []]);
        }
        if (! $log) {
            $this->messenger->editMessage($platform, $chatId, $messageId, $mergedText, ['inline_keyboard' => []]);
        }
    }

    private function reclassifyTransaction(
        User $user,
        string $platform,
        string $callbackId,
        int $chatId,
        int $messageId,
        int $transactionId,
        string $newType
    ): void {
        if (! $user->canRecordFinance()) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'فقط مدیر اجرایی و بخش فروش اجازه اصلاح مالی دارند.', true);

            return;
        }

        $transaction = Transaction::with('user')->find($transactionId);
        if (! $transaction || ! array_key_exists($newType, Transaction::typeLabels())) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'تراکنش پیدا نشد.', true);

            return;
        }

        $newCategory = match ($newType) {
            Transaction::TYPE_PASS_THROUGH => 'امانی و واسطه‌ای',
            Transaction::TYPE_DEBT_REPAYMENT => 'تسویه قرض / بدهی',
            Transaction::TYPE_PARTNER_WITHDRAWAL => 'برداشت شریک',
            Transaction::TYPE_CAPITAL_INJECTION => 'تامین سرمایه / تنخواه',
            default => $transaction->category,
        };

        $transaction->update([
            'type' => $newType,
            'category' => $newCategory,
        ]);

        $card = FinanceHashtagHandler::formatTransactionCard($transaction->fresh(), $transaction->user?->respectfulName() ?? $user->respectfulName());
        $card .= "\n\n✏️ <i>تصحیح نوع توسط " . TelegramBotService::escape($user->respectfulName()) . '</i>';

        $this->messenger->answerCallbackQuery($platform, $callbackId, 'نوع تراکنش به «' . Transaction::typeLabel($newType) . '» تغییر یافت ✅');
        $this->messenger->editMessage($platform, $chatId, $messageId, $card, FinanceHashtagHandler::buildCorrectionKeyboard($transaction->id));
    }

    private function deleteTransaction(
        User $user,
        string $platform,
        string $callbackId,
        int $chatId,
        int $messageId,
        int $transactionId
    ): void {
        if (! $user->canManageBankSmsCallbacks()) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'شما اجازه حذف تراکنش را ندارید.', true);

            return;
        }

        $transaction = Transaction::with('bankSmsLog')->find($transactionId);
        if (! $transaction) {
            $this->messenger->answerCallbackQuery($platform, $callbackId, 'این تراکنش قبلاً حذف شده است.');

            return;
        }

        $log = $transaction->bankSmsLog;
        if ($log) {
            $log->update([
                'transaction_id' => null,
                'status' => BankSmsLog::STATUS_DELETED,
            ]);
        }

        InventoryMovement::where('reference_type', 'transaction')->where('reference_id', $transaction->id)->delete();
        $amountText = JalaliHelper::formatToman((int) $transaction->amount);
        $transaction->delete();

        $mention = TelegramBotService::mentionTag($user);
        $deletedText = "🗑 <b>تراکنش #{$transactionId}</b> ({$amountText}) توسط {$mention} از سیستم حذف شد.";

        $this->messenger->answerCallbackQuery($platform, $callbackId, "تراکنش #{$transactionId} حذف شد 🗑");

        if ($log?->telegram_chat_id && $log->telegram_message_id) {
            app(TelegramBotService::class)->editMessageText($log->telegram_chat_id, $log->telegram_message_id, $deletedText, 'HTML', ['inline_keyboard' => []]);
        }
        if ($log?->bale_chat_id && $log->bale_message_id) {
            app(\App\Services\BaleBotService::class)->editMessageText($log->bale_chat_id, $log->bale_message_id, $deletedText, ['inline_keyboard' => []]);
        }
        if (! $log) {
            $this->messenger->editMessage($platform, $chatId, $messageId, $deletedText, ['inline_keyboard' => []]);
        }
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
        $this->messenger->sendToPlatform($platform, $chatId, implode("\n", $lines), $messageId, ['inline_keyboard' => $buttons]);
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
