<?php

namespace App\Services\Telegram\Handlers;

use App\Models\InventoryMovement;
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

    public function handle(
        User $user,
        string $platform,
        int $externalUserId,
        string $text,
        int $chatId,
        int $messageId,
        ?string $imageFileId = null
    ): void {
        $name = $user->respectfulName();

        if (! $user->canRecordFinance()) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، ثبت تراکنش‌های #مالی فقط برای مدیریت اجرایی و بخش فروش فعال است. لطفاً رسید را برای مهرداد یا یوسف عزیز ارسال بفرمایید 🙏",
                $messageId
            );

            return;
        }

        if (Transaction::where('platform', $platform)->where('telegram_message_id', $messageId)->exists()) {
            return;
        }

        $categoriesList = implode('", "', Transaction::CATEGORIES);
        $attachmentPath = null;

        if ($imageFileId !== null) {
            $imageData = $this->fetchAndStoreReceiptImage($platform, $messageId, $imageFileId);

            if ($imageData === null) {
                $this->messenger->sendToPlatform(
                    $platform,
                    $chatId,
                    "{$name} عزیز، دانلود تصویر فیش با خطا مواجه شد 🙏 لطفاً تصویر را دوباره ارسال کنید یا مبلغ را به صورت متنی بنویسید.",
                    $messageId
                );

                return;
            }

            $attachmentPath = $imageData['path'];

            $visionPrompt = <<<PROMPT
You are a strict Iranian financial receipt & invoice OCR parser for an Iranian Mealworm Farm. Return STRICT JSON only.

CRITICAL CURRENCY RULES (RIAL vs TOMAN):
- Iranian POS slips and bank transfer screenshots often show amounts in ریال (Rial / IRR) OR تومان (Toman / IRT).
- If the receipt says "ریال" or "IRR", DIVIDE by 10 to convert to Iranian Toman!
- Always output `amount_toman` as an integer in Iranian Toman.
- If user caption gives context (e.g. "خرید ۱۰ گونی سبوس" or "فروش ۵ کیلو لارو به آقای حسینی 0912..."), combine the caption with the receipt amount/details!
- If multiple sub-items appear on an invoice, ALWAYS use the final settled total.
- type MUST be one of: "income", "expense", "capital_injection", "partner_withdrawal"
- category MUST be strictly one of: ["{$categoriesList}"]
- If category is "خرید سبوس", extract bran_bags and bran_kg if mentioned, else null.
- If type is "income" (a sale), extract customer_name, customer_phone, product_quantity_kg, and deliver_at_workshop (boolean, true unless delivery/shipping is mentioned), else null.
- description: short clean Persian summary.

Output JSON format:
{"type":"expense","amount_toman":0,"category":"متفرقه","description":"","bran_bags":null,"bran_kg":null,"customer_name":null,"customer_phone":null,"product_quantity_kg":null,"deliver_at_workshop":true}
PROMPT;

            $parsed = $this->ai->extractJsonFromImage(
                $visionPrompt,
                $text,
                $imageData['base64'],
                $imageData['mime']
            );
        } else {
            $systemPrompt = <<<PROMPT
You are a strict Persian financial parser for an Iranian Mealworm Farm. Return STRICT JSON only.

CRITICAL IRANIAN SHORTHAND & CURRENCY RULES:
- All amounts MUST be converted to Iranian Toman as an integer.
- Informal shorthand: "200 تومن کرایه" = 200000 Toman. "4500" or "4/500" or "۴.۵ میلیون" = 4500000 Toman. "۴ میلیون و ۷۰۰" = 4700000. "۵۰۰ هزار تومن" = 500000.
- If the message lists multiple sub-items AND a final settled total ("جمعاً", "مجموعاً", "واریزی", "کل"), ALWAYS use ONLY the final settled total as amount_toman.
- type MUST be one of:
  - "income": operational sales (فروش لارو زنده، فروش لارو خشک، فروش سوپرورم، فروش فراس، درآمد عملیاتی)
  - "expense": operational expenses (خرید سبوس، خرید هویج، خرید سوپرورم، سوخت، حقوق، بسته‌بندی، قبوض، متفرقه)
  - "capital_injection": partner funding, capital injection, or petty cash replenishment (تامین سرمایه، واریز تنخواه، آورده شریک)
  - "partner_withdrawal": partner taking money out for personal withdrawal (برداشت شریک)
- category MUST be strictly one of: ["{$categoriesList}"]
- If category is "خرید سبوس", extract bran_bags and bran_kg if mentioned, else null.
- If type is "income" (a sale), extract:
  - customer_name: buyer's name/shop if mentioned, else null
  - customer_phone: buyer's phone number if mentioned, else null
  - product_quantity_kg: sold weight in kg if mentioned, else null
  - deliver_at_workshop: true if workshop pickup or unspecified, false if sent/delivered/پیک/ارسال
- description: short clean Persian summary.

Output JSON format:
{"type":"expense","amount_toman":0,"category":"متفرقه","description":"","bran_bags":null,"bran_kg":null,"customer_name":null,"customer_phone":null,"product_quantity_kg":null,"deliver_at_workshop":true}
PROMPT;

            $parsed = $this->ai->extractJson($systemPrompt, $text);
        }

        if ($parsed === null) {
            if ($attachmentPath !== null) {
                Storage::disk('public')->delete($attachmentPath);
            }

            $errMsg = $this->ai->buildUserFriendlyErrorMessage(
                $name,
                "{$name} عزیز، مبلغ یا جزئیات فیش واضح نبود 🙏 لطفاً مبلغ دقیق را کنار #مالی بنویسید."
            );
            $this->messenger->sendToPlatform($platform, $chatId, $errMsg, $messageId);

            return;
        }

        if ((int) ($parsed['amount_toman'] ?? 0) <= 0) {
            if ($attachmentPath !== null) {
                Storage::disk('public')->delete($attachmentPath);
            }

            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، مبلغ تراکنش مشخص نبود 🙏 لطفاً مبلغ دقیق (به تومان) را بنویسید.",
                $messageId
            );

            return;
        }

        $allowedTypes = [
            Transaction::TYPE_INCOME,
            Transaction::TYPE_EXPENSE,
            Transaction::TYPE_CAPITAL_INJECTION,
            Transaction::TYPE_PARTNER_WITHDRAWAL,
        ];

        $type = in_array($parsed['type'] ?? '', $allowedTypes, true)
            ? $parsed['type']
            : Transaction::TYPE_EXPENSE;

        $category = in_array($parsed['category'] ?? '', Transaction::CATEGORIES, true)
            ? $parsed['category']
            : 'متفرقه';

        $amount = (int) $parsed['amount_toman'];
        $today = JalaliHelper::today()->toDateString();

        $transaction = Transaction::create([
            'user_id' => $user->id,
            'platform' => $platform,
            'type' => $type,
            'amount' => $amount,
            'category' => $category,
            'transaction_date' => $today,
            'description' => $parsed['description'] ?: $text,
            'attachment' => $attachmentPath,
            'source' => $platform,
            'telegram_message_id' => $messageId,
        ]);

        $branAddedKg = 0.0;
        if ($category === 'خرید سبوس') {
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

        // Auto-register Customer + Order on operational sales for 15-day SMS & CRM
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

        $typeIcon = match ($type) {
            Transaction::TYPE_INCOME => '💚',
            Transaction::TYPE_CAPITAL_INJECTION => '🏦',
            Transaction::TYPE_PARTNER_WITHDRAWAL => '💼',
            default => '🧾',
        };

        $formattedAmount = JalaliHelper::formatToman($amount);
        $typeLabel = Transaction::typeLabel($type);
        $jalaliDate = JalaliHelper::toJalaliDate($today);

        $lines = [
            "{$typeIcon} <b>تراکنش مالی ثبت شد</b> ({$jalaliDate})",
            '👤 <b>ثبت‌کننده:</b> ' . TelegramBotService::escape($name),
            '📂 <b>نوع:</b> ' . TelegramBotService::escape($typeLabel),
            '🏷 <b>دسته‌بندی:</b> ' . TelegramBotService::escape($category),
            '💰 <b>مبلغ:</b> <b>' . TelegramBotService::escape($formattedAmount) . '</b>',
            '📝 <b>شرح:</b> ' . TelegramBotService::escape((string) $transaction->description),
        ];

        if ($attachmentPath !== null) {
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
        } elseif ($type === Transaction::TYPE_INCOME) {
            $lines[] = '<i>💡 نکته: اگر نام و موبایل خریدار را کنار فروش بنویسید، مشتری و پیامک ۱۵ روزه خودکار ثبت می‌شوند.</i>';
        }

        $reply = implode("\n", $lines);
        $this->messenger->replyAndMirror($platform, $chatId, $messageId, $reply);

        $this->memory->rememberTurn($platform, $externalUserId, $user, '#مالی', $text, strip_tags($reply));
    }

    private function fetchAndStoreReceiptImage(string $platform, int $messageId, string $fileId): ?array
    {
        $bytes = $this->messenger->downloadFile($platform, $fileId);

        if ($bytes === null || strlen($bytes) === 0 || strlen($bytes) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->buffer($bytes);

        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];

        if (! isset($extMap[$mime])) {
            return null;
        }

        $ext = $extMap[$mime];
        $path = "transactions/receipt_{$platform}_{$messageId}_" . uniqid('', true) . ".{$ext}";

        Storage::disk('public')->put($path, $bytes);

        return [
            'path' => $path,
            'mime' => $mime,
            'base64' => base64_encode($bytes),
        ];
    }
}
