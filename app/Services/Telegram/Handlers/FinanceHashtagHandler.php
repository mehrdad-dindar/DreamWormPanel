<?php

namespace App\Services\Telegram\Handlers;

use App\Models\InventoryMovement;
use App\Models\TelegramUpdate;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ChatMemoryService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Services\SalesOrderSyncService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use finfo;
use Illuminate\Support\Facades\Storage;

class FinanceHashtagHandler
{
    private const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

    public function __construct(
        private readonly OpenRouterService $ai,
        private readonly ChatMemoryService $memory,
        private readonly MessengerService $messenger,
        private readonly SalesOrderSyncService $salesOrderSync,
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
        ?string $imageFileId = null,
        ?TelegramUpdate $updateRecord = null
    ): string {
        $name = $user->respectfulName();
        $botReplyId = $updateRecord?->bot_reply_message_id;

        if (! $user->canRecordFinance()) {
            $msg = "{$name} عزیز، ثبت تراکنش‌های #مالی فقط برای مدیریت اجرایی و بخش فروش فعال است. لطفاً رسید را برای مهرداد یا یوسف عزیز ارسال بفرمایید 🙏";
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $msg, false);

            return 'failed';
        }

        $today = JalaliHelper::today()->toDateString();

        // 1) Optimistic Draft Creation (Zero Data Loss even if AI fails)
        $transaction = Transaction::firstOrCreate(
            [
                'platform' => $platform,
                'telegram_message_id' => $messageId,
            ],
            [
                'user_id' => $user->id,
                'type' => Transaction::TYPE_EXPENSE,
                'amount' => 0,
                'category' => 'متفرقه',
                'transaction_date' => $today,
                'description' => $text,
                'source' => $platform,
                'ai_status' => Transaction::AI_STATUS_PENDING,
            ]
        );

        if ($transaction->ai_status === Transaction::AI_STATUS_COMPLETED && $transaction->amount > 0) {
            return 'completed';
        }

        // 2) Download & persist receipt photo immediately (or reuse persisted file on retry)
        $imageData = $this->resolveReceiptImage($platform, $messageId, $imageFileId, $transaction, $updateRecord);

        if ($imageFileId !== null && $imageData === null && blank($transaction->attachment)) {
            $errMsg = "{$name} عزیز، دانلود تصویر فیش با خطا مواجه شد 🙏 لطفاً تصویر را دوباره ارسال کنید یا مبلغ را متنی بنویسید.";
            $transaction->update(['ai_status' => Transaction::AI_STATUS_FAILED]);
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $errMsg, false);

            return 'failed';
        }

        $categoriesList = implode('", "', Transaction::CATEGORIES);
        $directionAndTypesGuide = <<<PROMPT
CRITICAL PERSIAN DIRECTION & ACCOUNTING RULES:
1. The ONLY 3 farm partners are: "مهرداد" (Mehrdad Dindar), "کسرا" (Kasra), "یوسف" (Yousef). Everyone else (e.g. میلاد جهانبخشی, حسین رستمی, etc.) is an OUTSIDE person!
2. DIRECTION OF "واریز" IN PERSIAN:
   - "واریز به [نام شخص]" / "پرداخت به [نام شخص]" / "کارت به کارت به [نام شخص]" = MONEY GOING OUT of the farm card!
   - ONLY "واریز به کارت کارگاه" / "واریز توسط [نام شخص]" / "دریافت از ..." = MONEY COMING IN to the farm card!
3. STRICT 6-TYPE CLASSIFICATION:
   - "income": operational sales of mealworm/superworm/frass/site orders.
   - "expense": operational workshop expenses (خرید سبوس، خرید هویج، خرید سوپرورم، لیبل، چاپ، بسته‌بندی، سوخت، قبوض، حقوق و دستمزد، متفرقه).
   - "capital_injection": ONLY when one of the 3 partners (مهرداد، کسرا، یوسف) injects money INTO the farm card.
   - "partner_withdrawal": when money goes OUT from the farm card TO one of the 3 partners (مهرداد، کسرا، یوسف), including repaying their earlier advance/bran money (e.g. "واریز ۱ میلیون به مهرداد بابت کم کردن حساب پول سبوس").
   - "debt_repayment": paying back a loan or debt to an OUTSIDE non-partner person (e.g. "واریز ۸ میلیون به حسین رستمی بابت بدهی تامین پول سبوس").
   - "pass_through": intermediary / trust money received from an OUTSIDE person to buy equipment/trays on their behalf, or paying for that pass-through purchase (e.g. "واریز ۱۰ میلیون توسط میلاد جهانبخشی جهت تهیه توری مولد").
4. If type is "capital_injection" or "partner_withdrawal", set `partner_name` to the involved partner strictly from ["مهرداد", "کسرا", "یوسف"], else null.
5. `category` MUST be strictly one of: ["{$categoriesList}"]
   - For "pass_through" use "امانی و واسطه‌ای".
   - For "debt_repayment" use "تسویه قرض / بدهی".
   - For "partner_withdrawal" use "برداشت شریک".
6. Convert ALL amounts to Iranian Toman as an integer:
   - If a receipt says "ریال" or "IRR", DIVIDE by 10!
   - Informal shorthand: "200 تومن کرایه" = 200000, "4/500" = 4500000, "۲۵۰۰۰۰۰ تومان" = 2500000.
   - If multiple items + final total ("جمعاً", "مجموعاً", "کل", "واریزی"), use ONLY the final settled total.
7. If category is "خرید سبوس", extract `bran_bags` and `bran_kg`, else null.
8. If type is "income", extract `customer_name`, `customer_phone`, `product_quantity_kg`, `deliver_at_workshop` (default true), else null.

Output STRICT JSON format only:
{"type":"expense","amount_toman":0,"category":"متفرقه","partner_name":null,"description":"","bran_bags":null,"bran_kg":null,"customer_name":null,"customer_phone":null,"product_quantity_kg":null,"deliver_at_workshop":true}
PROMPT;

        if ($imageData !== null) {
            $parsed = $this->ai->extractJsonFromImage(
                "You are a strict Iranian financial receipt OCR & accounting parser.\n{$directionAndTypesGuide}",
                $text,
                $imageData['base64'],
                $imageData['mime']
            );
        } else {
            $parsed = $this->ai->extractJson(
                "You are a strict Persian financial parser for an Iranian Mealworm Farm.\n{$directionAndTypesGuide}",
                $text
            );
        }

        if ($parsed === null) {
            $errCode = $this->ai->getLastError()['code'] ?? OpenRouterService::ERR_INVALID_JSON;
            $retryable = in_array($errCode, [
                OpenRouterService::ERR_RATE_LIMITED,
                OpenRouterService::ERR_NETWORK,
                OpenRouterService::ERR_PROVIDER,
            ], true);

            if ($retryable && $updateRecord !== null) {
                return 'retry';
            }

            $transaction->update(['ai_status' => Transaction::AI_STATUS_FAILED]);
            $errMsg = $this->ai->buildUserFriendlyErrorMessage(
                $name,
                "{$name} عزیز، مبلغ یا جزئیات تراکنش واضح نبود 🙏 لطفاً مبلغ دقیق (به تومان) را کنار #مالی بنویسید."
            );
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $errMsg, false);

            return 'failed';
        }

        if ((int) ($parsed['amount_toman'] ?? 0) <= 0) {
            $transaction->delete();
            $msg = "{$name} عزیز، مبلغ تراکنش مشخص نبود 🙏 لطفاً مبلغ دقیق (به تومان) را کنار #مالی بنویسید.";
            $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $msg, false);

            return 'failed';
        }

        $allowedTypes = array_keys(Transaction::typeLabels());
        $type = in_array($parsed['type'] ?? '', $allowedTypes, true)
            ? $parsed['type']
            : Transaction::TYPE_EXPENSE;

        $category = in_array($parsed['category'] ?? '', Transaction::CATEGORIES, true)
            ? $parsed['category']
            : match ($type) {
                Transaction::TYPE_PASS_THROUGH => 'امانی و واسطه‌ای',
                Transaction::TYPE_DEBT_REPAYMENT => 'تسویه قرض / بدهی',
                Transaction::TYPE_PARTNER_WITHDRAWAL => 'برداشت شریک',
                Transaction::TYPE_CAPITAL_INJECTION => 'تامین سرمایه / تنخواه',
                default => 'متفرقه',
            };

        $amount = (int) $parsed['amount_toman'];

        // Attribute partner capital/withdrawal to the actual named partner so settlement stays exact
        $ownerUserId = $user->id;
        if (in_array($type, [Transaction::TYPE_CAPITAL_INJECTION, Transaction::TYPE_PARTNER_WITHDRAWAL], true) && filled($parsed['partner_name'] ?? null)) {
            $namedPartner = User::where('persian_name', trim((string) $parsed['partner_name']))
                ->orWhere('name', trim((string) $parsed['partner_name']))
                ->first();
            if ($namedPartner) {
                $ownerUserId = $namedPartner->id;
            }
        }

        $transaction->update([
            'user_id' => $ownerUserId,
            'type' => $type,
            'amount' => $amount,
            'category' => $category,
            'description' => $parsed['description'] ?: $text,
            'ai_status' => Transaction::AI_STATUS_COMPLETED,
        ]);

        // Idempotent bran stock increase
        $branAddedKg = 0.0;
        if ($category === 'خرید سبوس' && ! InventoryMovement::where('reference_type', 'transaction')->where('reference_id', $transaction->id)->exists()) {
            $branBagKg = (float) config('farm.units.bran_bag_kg', 33.0);
            $branAddedKg = round(
                max(0, (float) ($parsed['bran_kg'] ?? 0)) + (max(0, (float) ($parsed['bran_bags'] ?? 0)) * $branBagKg),
                2
            );

            if ($branAddedKg > 0) {
                InventoryMovement::create([
                    'item' => InventoryMovement::ITEM_BRAN,
                    'movement_type' => InventoryMovement::TYPE_IN,
                    'quantity_kg' => $branAddedKg,
                    'signed_quantity_kg' => $branAddedKg,
                    'reference_type' => 'transaction',
                    'reference_id' => $transaction->id,
                    'user_id' => $user->id,
                    'movement_date' => $today,
                    'notes' => "ورود سبوس از تراکنش مالی #{$transaction->id}",
                ]);
            }
        }

        $orderSyncResult = null;
        if ($type === Transaction::TYPE_INCOME) {
            $qtyKg = isset($parsed['product_quantity_kg']) && is_numeric($parsed['product_quantity_kg'])
                ? (float) $parsed['product_quantity_kg']
                : null;

            $orderSyncResult = $this->salesOrderSync->syncFromIncomeTransaction(
                recordedBy: $user,
                transaction: $transaction,
                customerName: $parsed['customer_name'] ?? null,
                customerPhone: $parsed['customer_phone'] ?? null,
                quantityKg: $qtyKg,
                deliverAtWorkshop: (bool) ($parsed['deliver_at_workshop'] ?? true),
            );
        }

        $reply = self::formatTransactionCard($transaction, $user->respectfulName(), $branAddedKg, $orderSyncResult);
        $replyMarkup = self::buildCorrectionKeyboard($transaction->id);

        $this->messenger->editOrReplyAndMirror($platform, $chatId, $messageId, $botReplyId, $reply, true, $replyMarkup);
        $this->memory->rememberTurn($platform, $externalUserId, $user, '#مالی', $text, strip_tags($reply));

        return 'completed';
    }

    public static function formatTransactionCard(
        Transaction $transaction,
        string $recorderName,
        float $branAddedKg = 0.0,
        ?array $orderSyncResult = null
    ): string {
        $typeIcon = Transaction::typeIcon($transaction->type);
        $formattedAmount = JalaliHelper::formatToman((int) $transaction->amount);
        $typeLabel = Transaction::typeLabel($transaction->type);
        $jalaliDate = JalaliHelper::toJalaliDate($transaction->transaction_date ?? $transaction->created_at);

        $lines = [
            "{$typeIcon} <b>تراکنش مالی ثبت شد</b> (#{$transaction->id} | {$jalaliDate})",
            '👤 <b>ثبت‌کننده:</b> ' . TelegramBotService::escape($recorderName),
            '📂 <b>نوع:</b> ' . TelegramBotService::escape($typeLabel),
            '🏷 <b>دسته‌بندی:</b> ' . TelegramBotService::escape((string) $transaction->category),
            '💰 <b>مبلغ:</b> <b>' . TelegramBotService::escape($formattedAmount) . '</b>',
            '📝 <b>شرح:</b> ' . TelegramBotService::escape((string) $transaction->description),
        ];

        if (filled($transaction->attachment)) {
            $lines[] = '📎 <b>تصویر فیش:</b> به پرونده تراکنش در پنل پیوست شد ✅';
        }
        if ($branAddedKg > 0) {
            $lines[] = '🌾 <b>افزایش موجودی انبار سبوس:</b> +' . JalaliHelper::toPersianDigits($branAddedKg) . ' کیلوگرم';
        }

        if ($orderSyncResult !== null) {
            $smsHint = $orderSyncResult['sms_active']
                ? 'پیامک یادآوری ۱۵ روزه و پیگیری CRM فعال شد ✅'
                : '⚠️ برای فعال شدن پیامک ۱۵ روزه، شماره موبایل مشتری را در پنل تکمیل کنید.';

            $lines[] = "🛍 <b>سفارش #{$orderSyncResult['order_id']}</b> برای مشتری «"
                . TelegramBotService::escape($orderSyncResult['customer_name']) . "» ثبت شد ({$smsHint})";
        } elseif ($transaction->type === Transaction::TYPE_INCOME) {
            $lines[] = '<i>💡 نکته: اگر نام و موبایل خریدار را کنار فروش بنویسید، مشتری و پیامک ۱۵ روزه خودکار ثبت می‌شوند.</i>';
        }

        return implode("\n", $lines);
    }

    public static function buildCorrectionKeyboard(int $transactionId): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '🧾 هزینه', 'callback_data' => "tx:type:{$transactionId}:expense"],
                    ['text' => '💚 درآمد', 'callback_data' => "tx:type:{$transactionId}:income"],
                    ['text' => '💼 برداشت شریک', 'callback_data' => "tx:type:{$transactionId}:partner_withdrawal"],
                ],
                [
                    ['text' => '🤝 امانی', 'callback_data' => "tx:type:{$transactionId}:pass_through"],
                    ['text' => '💳 تسویه بدهی', 'callback_data' => "tx:type:{$transactionId}:debt_repayment"],
                    ['text' => '🗑 حذف', 'callback_data' => "tx:delete:{$transactionId}"],
                ],
            ],
        ];
    }

    private function resolveReceiptImage(
        string $platform,
        int $messageId,
        ?string $fileId,
        Transaction $transaction,
        ?TelegramUpdate $updateRecord
    ): ?array {
        $existingPath = $transaction->attachment ?: $updateRecord?->attachment_path;

        if (filled($existingPath) && Storage::disk('public')->exists($existingPath)) {
            $bytes = Storage::disk('public')->get($existingPath);
            $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

            return [
                'path' => $existingPath,
                'mime' => $mime ?: 'image/jpeg',
                'base64' => base64_encode($bytes),
            ];
        }

        if ($fileId === null) {
            return null;
        }

        $bytes = $this->messenger->downloadFile($platform, $fileId);
        if ($bytes === null || strlen($bytes) === 0 || strlen($bytes) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];

        if (! isset($extMap[$mime])) {
            return null;
        }

        $path = "transactions/receipt_{$platform}_{$messageId}_" . uniqid('', true) . ".{$extMap[$mime]}";
        Storage::disk('public')->put($path, $bytes);

        $transaction->update(['attachment' => $path]);
        $updateRecord?->update(['attachment_path' => $path]);

        return [
            'path' => $path,
            'mime' => $mime,
            'base64' => base64_encode($bytes),
        ];
    }
}
