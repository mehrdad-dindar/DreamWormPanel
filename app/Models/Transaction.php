<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';
    public const TYPE_CAPITAL_INJECTION = 'capital_injection';
    public const TYPE_PARTNER_WITHDRAWAL = 'partner_withdrawal';
    public const TYPE_DEBT_REPAYMENT = 'debt_repayment';
    public const TYPE_PASS_THROUGH = 'pass_through';

    public const AI_STATUS_PENDING = 'pending';
    public const AI_STATUS_COMPLETED = 'completed';
    public const AI_STATUS_FAILED = 'failed';

    public const CATEGORIES = [
        'خرید سبوس',
        'خرید هویج',
        'خرید سوپرورم',
        'سوخت و بنزین',
        'فروش لارو زنده',
        'فروش لارو خشک',
        'فروش سوپرورم',
        'فروش فراس',
        'حقوق و دستمزد',
        'بسته‌بندی و ملزومات',
        'قبوض و انرژی',
        'تامین سرمایه / تنخواه',
        'برداشت شریک',
        'تسویه قرض / بدهی',
        'امانی و واسطه‌ای',
        'سفارش سایت',
        'متفرقه',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transaction_date' => 'date',
            'telegram_message_id' => 'integer',
        ];
    }

    public static function typeLabels(): array
    {
        return [
            self::TYPE_INCOME => 'درآمد عملیاتی',
            self::TYPE_EXPENSE => 'هزینه عملیاتی',
            self::TYPE_CAPITAL_INJECTION => 'آورده / تامین سرمایه شریک',
            self::TYPE_PARTNER_WITHDRAWAL => 'برداشت / بازپرداخت به شریک',
            self::TYPE_DEBT_REPAYMENT => 'تسویه قرض / بدهی غیرشریک',
            self::TYPE_PASS_THROUGH => 'امانی / واسطه‌ای (خرید برای غیر)',
        ];
    }

    public static function typeLabel(?string $type): string
    {
        return self::typeLabels()[$type] ?? (string) $type;
    }

    public static function typeIcon(?string $type): string
    {
        return match ($type) {
            self::TYPE_INCOME => '💚',
            self::TYPE_CAPITAL_INJECTION => '🏦',
            self::TYPE_PARTNER_WITHDRAWAL => '💼',
            self::TYPE_DEBT_REPAYMENT => '💳',
            self::TYPE_PASS_THROUGH => '🤝',
            default => '🧾',
        };
    }

    public static function categoryOptions(): array
    {
        return array_combine(self::CATEGORIES, self::CATEGORIES);
    }

    public function scopeCompletedAi(Builder $query): Builder
    {
        return $query->where('ai_status', self::AI_STATUS_COMPLETED);
    }

    public function scopeOperationalIncome(Builder $query): Builder
    {
        return $query->completedAi()->where('type', self::TYPE_INCOME);
    }

    public function scopeOperationalExpense(Builder $query): Builder
    {
        return $query->completedAi()->where('type', self::TYPE_EXPENSE);
    }

    public function scopeCapitalInjection(Builder $query): Builder
    {
        return $query->completedAi()->where('type', self::TYPE_CAPITAL_INJECTION);
    }

    public function scopePartnerWithdrawal(Builder $query): Builder
    {
        return $query->completedAi()->where('type', self::TYPE_PARTNER_WITHDRAWAL);
    }

    public function scopeDebtRepayment(Builder $query): Builder
    {
        return $query->completedAi()->where('type', self::TYPE_DEBT_REPAYMENT);
    }

    public function scopePassThrough(Builder $query): Builder
    {
        return $query->completedAi()->where('type', self::TYPE_PASS_THROUGH);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bankSmsLog(): HasOne
    {
        return $this->hasOne(BankSmsLog::class);
    }
}
