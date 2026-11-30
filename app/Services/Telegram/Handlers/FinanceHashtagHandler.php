<?php

namespace App\Services\Telegram\Handlers;

use App\Models\InventoryMovement;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ChatMemoryService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;

class FinanceHashtagHandler
{
    public function __construct(
        private readonly OpenRouterService $ai,
        private readonly ChatMemoryService $memory,
        private readonly MessengerService $messenger,
    ) {}

    public function handle(User $user, string $platform, int $externalUserId, string $text, int $chatId, int $messageId): void
    {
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

        $systemPrompt = <<<PROMPT
You are a strict Persian financial parser for an Iranian Mealworm Farm. Return STRICT JSON only.

CRITICAL IRANIAN SHORTHAND & CURRENCY RULES:
- All amounts MUST be converted to Iranian Toman as an integer.
- Informal shorthand: "200 تومن کرایه" or "200 تومن" in transport/petty cash context = 200000 Toman. "4500" or "4/500" or "۴.۵ میلیون" = 4500000 Toman. "۴ میلیون و ۷۰۰" = 4700000. "۵۰۰ هزار تومن" = 500000.
- If the message lists multiple sub-items AND a final settled total ("جمعاً", "مجموعاً", "واریزی", "کل"), ALWAYS use ONLY the final settled total as amount_toman.
- type MUST be one of:
  - "income": operational sales (فروش لارو زنده، فروش لارو خشک، فروش فراس، درآمد عملیاتی)
  - "expense": operational expenses (خرید سبوس، خرید هویج، سوخت، حقوق، بسته‌بندی، قبوض، متفرقه)
  - "capital_injection": partner funding, capital injection, or petty cash replenishment (تامین سرمایه، واریز تنخواه، آورده شریک)
  - "partner_withdrawal": partner taking money out for personal withdrawal (برداشت شریک)
- category MUST be strictly one of: ["{$categoriesList}"]
- If category is "خرید سبوس", extract bran_bags (if mentioned in bags/گونی) and bran_kg (if mentioned in kg/کیلو), else null.
- description: short clean Persian summary.

Output JSON format:
{"type":"expense","amount_toman":0,"category":"متفرقه","description":"","bran_bags":null,"bran_kg":null}
PROMPT;

        $parsed = $this->ai->extractJson($systemPrompt, $text);

        if ($parsed === null) {
            $errMsg = $this->ai->buildUserFriendlyErrorMessage(
                $name,
                "{$name} عزیز، مبلغ یا جزئیات تراکنش مالی مشخص نبود 🙏 لطفاً مبلغ دقیق (به تومان) و بابت آن را دوباره ارسال بفرمایید."
            );
            $this->messenger->sendToPlatform($platform, $chatId, $errMsg, $messageId);

            return;
        }

        if ((int) ($parsed['amount_toman'] ?? 0) <= 0) {
            $this->messenger->sendToPlatform(
                $platform,
                $chatId,
                "{$name} عزیز، مبلغ تراکنش مشخص نبود 🙏 لطفاً مبلغ دقیق (به تومان) را کنار شرح تراکنش بنویسید.",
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
            'source' => $platform,
            'telegram_message_id' => $messageId,
        ]);

        $branAddedKg = 0.0;
        if ($category === 'خرید سبوس') {
            $branBagKg = (float) config('farm.units.bran_bag_kg', 50);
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

        if ($branAddedKg > 0) {
            $lines[] = '🌾 <b>افزایش موجودی انبار سبوس:</b> +' . JalaliHelper::toPersianDigits($branAddedKg) . ' کیلوگرم';
        }

        $reply = implode("\n", $lines);
        $this->messenger->replyAndMirror($platform, $chatId, $messageId, $reply);

        $this->memory->rememberTurn($platform, $externalUserId, $user, '#مالی', $text, strip_tags($reply));
    }
}
