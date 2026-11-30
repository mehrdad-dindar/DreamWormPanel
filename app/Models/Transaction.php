<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';
    public const TYPE_CAPITAL_INJECTION = 'capital_injection';
    public const TYPE_PARTNER_WITHDRAWAL = 'partner_withdrawal';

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
            self::TYPE_CAPITAL_INJECTION => 'تامین سرمایه / تنخواه',
            self::TYPE_PARTNER_WITHDRAWAL => 'برداشت شریک',
        ];
    }

    public static function typeLabel(?string $type): string
    {
        return self::typeLabels()[$type] ?? (string) $type;
    }

    public static function categoryOptions(): array
    {
        return array_combine(self::CATEGORIES, self::CATEGORIES);
    }

    public function scopeOperationalIncome(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_INCOME);
    }

    public function scopeOperationalExpense(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_EXPENSE);
    }

    public function scopeCapitalInjection(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_CAPITAL_INJECTION);
    }

    public function scopePartnerWithdrawal(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_PARTNER_WITHDRAWAL);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
