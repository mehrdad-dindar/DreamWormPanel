<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    public const TYPE_PERIODIC = 'periodic';
    public const TYPE_DAILY = 'daily';
    public const TYPE_PROJECT = 'project';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'deadline' => 'date',
            'completed_at' => 'datetime',
            'telegram_message_id' => 'integer',
            'completion_telegram_message_id' => 'integer',
        ];
    }

    public static function typeLabels(): array
    {
        return [
            self::TYPE_PERIODIC => 'دوره‌ای',
            self::TYPE_DAILY => 'روزانه',
            self::TYPE_PROJECT => 'پروژه‌ای',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'انجام‌نشده',
            self::STATUS_IN_PROGRESS => 'در حال انجام',
            self::STATUS_COMPLETED => 'انجام‌شده',
            self::STATUS_CANCELLED => 'لغوشده',
        ];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_IN_PROGRESS]);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function assignedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function accountableUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accountable_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
