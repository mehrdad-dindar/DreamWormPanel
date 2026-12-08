<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    public const CURRENCY_RIAL = 'rial';
    public const CURRENCY_TOMAN = 'toman';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_balance_toman' => 'integer',
            'last_sms_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function defaultUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_user_id');
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(BankSmsLog::class);
    }

    public function maskedAccountNumber(): string
    {
        $num = (string) $this->account_number;
        if (strlen($num) <= 6) {
            return $num;
        }

        return '...' . substr($num, -6);
    }
}
