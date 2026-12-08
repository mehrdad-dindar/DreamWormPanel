<?php

namespace App\Services;

use App\Jobs\BroadcastBankSmsNotificationJob;
use App\Models\BankAccount;
use App\Models\BankSmsLog;
use App\Models\InventoryMovement;
use App\Models\Transaction;
use App\Models\User;
use App\Support\JalaliHelper;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class BankSmsService
{
    public const SLUG_MAP = [
        'live_larvae' => ['type' => Transaction::TYPE_INCOME, 'category' => 'فروش لارو زنده'],
        'dried_larvae' => ['type' => Transaction::TYPE_INCOME, 'category' => 'فروش لارو خشک'],
        'frass' => ['type' => Transaction::TYPE_INCOME, 'category' => 'فروش فراس'],
        'capital' => ['type' => Transaction::TYPE_CAPITAL_INJECTION, 'category' => 'تامین سرمایه / تنخواه'],
        'trust' => ['type' => Transaction::TYPE_PASS_THROUGH, 'category' => 'امانی و واسطه‌ای'],
        'bran' => ['type' => Transaction::TYPE_EXPENSE, 'category' => 'خرید سبوس'],
        'carrot' => ['type' => Transaction::TYPE_EXPENSE, 'category' => 'خرید هویج'],
        'fuel' => ['type' => Transaction::TYPE_EXPENSE, 'category' => 'سوخت و بنزین'],
        'packaging' => ['type' => Transaction::TYPE_EXPENSE, 'category' => 'بسته‌بندی و ملزومات'],
        'energy' => ['type' => Transaction::TYPE_EXPENSE, 'category' => 'قبوض و انرژی'],
        'withdrawal' => ['type' => Transaction::TYPE_PARTNER_WITHDRAWAL, 'category' => 'برداشت شریک'],
        'debt' => ['type' => Transaction::TYPE_DEBT_REPAYMENT, 'category' => 'تسویه قرض / بدهی'],
    ];

    public function __construct(
        private readonly BankSmsParserService $parser,
    ) {}

    public function processIncomingSms(
        string $sender,
        string $rawBody,
        ?string $deviceReceivedAt = null,
        ?string $deviceId = null
    ): array {
        $normalizedSender = strtoupper(trim($sender));
        $parsed = $this->parser->parse($rawBody, $normalizedSender);

        if ($parsed === null) {
            $fallbackHash = hash('sha256', $normalizedSender . '|' . trim($rawBody));
            try {
                BankSmsLog::create([
                    'sender' => $normalizedSender,
                    'sms_hash' => $fallbackHash,
                    'raw_body' => $rawBody,
                    'device_id' => $deviceId,
                    'device_received_at' => $deviceReceivedAt ? Carbon::parse($deviceReceivedAt) : now(),
                    'status' => BankSmsLog::STATUS_IGNORED_UNPARSED,
                    'error_message' => 'پیامک فاقد ساختار واریز/برداشت معتبر بود.',
                ]);
            } catch (QueryException) {
                return ['status' => 'duplicate'];
            }

            return ['status' => 'ignored_unparsed'];
        }

        // Idempotency check
        if (BankSmsLog::where('sms_hash', $parsed['sms_hash'])->exists()) {
            return ['status' => 'duplicate'];
        }

        // Resolve variable bank account dynamically from DB
        $bankAccount = BankAccount::active()
            ->where('account_number', $parsed['account_number'])
            ->first();

        if (! $bankAccount) {
            try {
                BankSmsLog::create([
                    'sender' => $normalizedSender,
                    'account_number' => $parsed['account_number'],
                    'sms_hash' => $parsed['sms_hash'],
                    'direction' => $parsed['direction'],
                    'raw_body' => $rawBody,
                    'device_id' => $deviceId,
                    'device_received_at' => $deviceReceivedAt ? Carbon::parse($deviceReceivedAt) : now(),
                    'status' => BankSmsLog::STATUS_IGNORED_UNKNOWN_ACCOUNT,
                    'error_message' => "شماره حساب {$parsed['account_number']} در پنل ثبت یا فعال نشده است.",
                ]);
            } catch (QueryException) {
                return ['status' => 'duplicate'];
            }

            return ['status' => 'ignored_unknown_account'];
        }

        $divisor = $bankAccount->currency_unit === BankAccount::CURRENCY_RIAL ? 10 : 1;
        $amountToman = (int) round($parsed['raw_amount'] / $divisor);
        $balanceToman = $parsed['raw_balance'] !== null
            ? (int) round($parsed['raw_balance'] / $divisor)
            : null;

        if ($amountToman <= 0) {
            return ['status' => 'ignored_zero_amount'];
        }

        $txType = $parsed['direction'] === 'credit'
            ? Transaction::TYPE_INCOME
            : Transaction::TYPE_EXPENSE;

        $defaultUserId = $bankAccount->default_user_id
            ?? User::role(User::ROLE_SUPERVISOR)->value('id')
            ?? User::first()?->id;

        if (! $defaultUserId) {
            return ['status' => 'failed', 'message' => 'No owner user configured'];
        }

        // Check for possible matching #مالی transaction within ±12 hours (without blocking save)
        $matchedTx = $this->findPotentialDuplicateTransaction($txType, $amountToman, $parsed['transaction_date']);

        [$log, $transaction] = DB::transaction(function () use (
            $bankAccount,
            $normalizedSender,
            $parsed,
            $txType,
            $amountToman,
            $balanceToman,
            $defaultUserId,
            $rawBody,
            $deviceReceivedAt,
            $deviceId
        ) {
            $dirLabel = $parsed['direction'] === 'credit' ? 'واریز به حساب' : 'برداشت از حساب';
            $balanceLabel = $balanceToman !== null ? ' | مانده: ' . JalaliHelper::formatToman($balanceToman) : '';

            $transaction = Transaction::create([
                'user_id' => $defaultUserId,
                'type' => $txType,
                'amount' => $amountToman,
                'category' => 'متفرقه',
                'transaction_date' => $parsed['transaction_date'],
                'description' => "ثبت خودکار از پیامک بانک ({$dirLabel} {$bankAccount->title} | {$parsed['jalali_datetime']}{$balanceLabel})",
                'source' => 'bank_sms',
                'ai_status' => Transaction::AI_STATUS_COMPLETED,
            ]);

            $log = BankSmsLog::create([
                'bank_account_id' => $bankAccount->id,
                'transaction_id' => $transaction->id,
                'sender' => $normalizedSender,
                'account_number' => $parsed['account_number'],
                'sms_hash' => $parsed['sms_hash'],
                'direction' => $parsed['direction'],
                'amount_toman' => $amountToman,
                'balance_toman' => $balanceToman,
                'sms_jalali_datetime' => $parsed['jalali_datetime'],
                'transaction_date' => $parsed['transaction_date'],
                'raw_body' => $rawBody,
                'device_id' => $deviceId,
                'device_received_at' => $deviceReceivedAt ? Carbon::parse($deviceReceivedAt) : now(),
                'status' => BankSmsLog::STATUS_PROCESSED,
            ]);

            if ($balanceToman !== null) {
                $bankAccount->update([
                    'last_balance_toman' => $balanceToman,
                    'last_sms_at' => now(),
                ]);
            }

            return [$log, $transaction];
        });

        match (config('services.messenger.dispatch_mode', 'queue')) {
            'after_response' => BroadcastBankSmsNotificationJob::dispatchAfterResponse($log->id, $matchedTx?->id),
            'sync' => BroadcastBankSmsNotificationJob::dispatchSync($log->id, $matchedTx?->id),
            default => BroadcastBankSmsNotificationJob::dispatch($log->id, $matchedTx?->id),
        };

        return [
            'status' => 'processed',
            'transaction_id' => $transaction->id,
            'bank_sms_log_id' => $log->id,
            'amount_toman' => $amountToman,
        ];
    }

    public function findPotentialDuplicateTransaction(string $type, int $amountToman, string $transactionDate): ?Transaction
    {
        $date = Carbon::parse($transactionDate);

        return Transaction::with('user')
            ->completedAi()
            ->where('source', '!=', 'bank_sms')
            ->where('amount', $amountToman)
            ->where('type', $type)
            ->whereDate('transaction_date', '>=', $date->copy()->subDay()->toDateString())
            ->whereDate('transaction_date', '<=', $date->copy()->addDay()->toDateString())
            ->latest('id')
            ->first();
    }

    public function formatCardMessage(
        Transaction $transaction,
        BankAccount $account,
        BankSmsLog $log,
        ?Transaction $matchedTx = null
    ): string {
        $isCredit = $log->direction === 'credit';
        $headerIcon = $isCredit ? '💚' : '🔻';
        $directionTitle = $isCredit ? 'واریز به حساب بانکی ثبت شد' : 'برداشت از حساب بانکی ثبت شد';

        $lines = [
            "{$headerIcon} <b>{$directionTitle}</b> (#{$transaction->id} | " . JalaliHelper::toPersianDigits((string) $log->sms_jalali_datetime) . ')',
            '🏦 <b>حساب:</b> ' . TelegramBotService::escape($account->title) . ' (<code>' . TelegramBotService::escape($account->maskedAccountNumber()) . '</code>)',
            '💰 <b>مبلغ:</b> <b>' . TelegramBotService::escape(JalaliHelper::formatToman((int) $transaction->amount)) . '</b>',
        ];

        if ($log->balance_toman !== null) {
            $lines[] = '💳 <b>مانده حساب:</b> ' . TelegramBotService::escape(JalaliHelper::formatToman((int) $log->balance_toman));
        }

        $lines[] = '📂 <b>نوع حسابداری:</b> ' . TelegramBotService::escape(Transaction::typeLabel($transaction->type));
        $lines[] = '🏷 <b>دسته‌بندی:</b> ' . TelegramBotService::escape((string) $transaction->category);
        $lines[] = '📝 <b>توضیح:</b> ' . TelegramBotService::escape((string) $transaction->description);

        if ($matchedTx !== null) {
            $matchedUser = $matchedTx->user?->respectfulName() ?? 'تیم';
            $lines[] = '';
            $lines[] = "⚠️ <b>هشدار تطبیق:</b> یک تراکنش هم‌مبلغ (<code>#{$matchedTx->id}</code> — «"
                . TelegramBotService::escape((string) $matchedTx->category)
                . "» ثبت توسط {$matchedUser}) در سیستم وجود دارد. در صورت یکی بودن، دکمه <b>ادغام</b> را بزنید تا تکراری محاسبه نشود.";
        }

        return implode("\n", $lines);
    }

    public function buildInlineKeyboard(Transaction $transaction, ?Transaction $matchedTx = null): array
    {
        $id = $transaction->id;
        $isCredit = $transaction->type === Transaction::TYPE_INCOME
            || $transaction->bankSmsLog?->direction === 'credit';

        if ($isCredit) {
            $rows = [
                [
                    ['text' => '🪱 فروش لارو زنده', 'callback_data' => "tx:cat:{$id}:live_larvae"],
                    ['text' => '📦 فروش لارو خشک', 'callback_data' => "tx:cat:{$id}:dried_larvae"],
                    ['text' => '🌱 فروش فراس', 'callback_data' => "tx:cat:{$id}:frass"],
                ],
                [
                    ['text' => '🏦 آورده شریک', 'callback_data' => "tx:cat:{$id}:capital"],
                    ['text' => '🤝 امانی / واسطه‌ای', 'callback_data' => "tx:cat:{$id}:trust"],
                ],
            ];
        } else {
            $rows = [
                [
                    ['text' => '🌾 خرید سبوس', 'callback_data' => "tx:cat:{$id}:bran"],
                    ['text' => '🥕 خرید هویج', 'callback_data' => "tx:cat:{$id}:carrot"],
                    ['text' => '⛽ سوخت و بنزین', 'callback_data' => "tx:cat:{$id}:fuel"],
                ],
                [
                    ['text' => '💼 برداشت شریک', 'callback_data' => "tx:cat:{$id}:withdrawal"],
                    ['text' => '💳 تسویه بدهی', 'callback_data' => "tx:cat:{$id}:debt"],
                    ['text' => '🤝 امانی', 'callback_data' => "tx:cat:{$id}:trust"],
                ],
            ];
        }

        $actionRow = [
            ['text' => '✏️ ثبت توضیح', 'callback_data' => "tx:note:{$id}"],
        ];

        if ($matchedTx !== null) {
            $actionRow[] = ['text' => "🔗 ادغام با #{$matchedTx->id}", 'callback_data' => "tx:merge:{$id}:{$matchedTx->id}"];
        }

        $actionRow[] = ['text' => '🗑 حذف', 'callback_data' => "tx:delete:{$id}"];
        $rows[] = $actionRow;

        return ['inline_keyboard' => $rows];
    }

    public function syncCardAcrossPlatforms(
        Transaction $transaction,
        string $footerHtml = '',
        ?array $overrideKeyboard = null
    ): void {
        $log = $transaction->bankSmsLog()->with('bankAccount')->first();
        if (! $log || ! $log->bankAccount) {
            return;
        }

        $html = $this->formatCardMessage($transaction, $log->bankAccount, $log) . $footerHtml;
        $keyboard = $overrideKeyboard ?? $this->buildInlineKeyboard($transaction);

        if ($log->telegram_chat_id && $log->telegram_message_id) {
            app(TelegramBotService::class)->editMessageText(
                $log->telegram_chat_id,
                $log->telegram_message_id,
                $html,
                'HTML',
                $keyboard
            );
        }

        if ($log->bale_chat_id && $log->bale_message_id) {
            app(BaleBotService::class)->editMessageText(
                $log->bale_chat_id,
                $log->bale_message_id,
                $html,
                $keyboard
            );
        }
    }

    public function mergeWithExisting(Transaction $bankTx, Transaction $existingTx, User $actor): void
    {
        $log = $bankTx->bankSmsLog;

        DB::transaction(function () use ($bankTx, $existingTx, $log, $actor) {
            $balanceNote = ($log && $log->balance_toman !== null)
                ? ' | مانده بانک: ' . JalaliHelper::formatToman((int) $log->balance_toman)
                : '';

            $existingTx->update([
                'description' => trim((string) $existingTx->description)
                    . "\n[تطبیق و تایید با پیامک بانکی توسط {$actor->respectfulName()}{$balanceNote}]",
            ]);

            if ($log) {
                $log->update([
                    'transaction_id' => $existingTx->id,
                    'status' => BankSmsLog::STATUS_MERGED,
                ]);
            }

            InventoryMovement::where('reference_type', 'transaction')
                ->where('reference_id', $bankTx->id)
                ->delete();

            $bankTx->delete();
        });
    }
}
