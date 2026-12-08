<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankSmsLog extends Model
{
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_IGNORED_UNKNOWN_ACCOUNT = 'ignored_unknown_account';
    public const STATUS_IGNORED_UNPARSED = 'ignored_unparsed';
    public const STATUS_MERGED = 'merged';
    public const STATUS_DELETED = 'deleted';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_toman' => 'integer',
            'balance_toman' => 'integer',
            'transaction_date' => 'date',
            'device_received_at' => 'datetime',
            'telegram_chat_id' => 'integer',
            'telegram_message_id' => 'integer',
            'bale_chat_id' => 'integer',
            'bale_message_id' => 'integer',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PROCESSED => 'ثبت‌شده',
            self::STATUS_MERGED => 'ادغام‌شده با #مالی',
            self::STATUS_DELETED => 'حذف‌شده',
            self::STATUS_IGNORED_UNKNOWN_ACCOUNT => 'حساب نامعتبر / غیرفعال',
            self::STATUS_IGNORED_UNPARSED => 'پیامک غیرتراکنشی',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
