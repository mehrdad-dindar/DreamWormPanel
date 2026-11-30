<?php

namespace App\Models;

use App\Support\JalaliHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Batch extends Model
{
    public const STAGE_BEETLE = 'beetle';
    public const STAGE_EGG_MICRO = 'egg_micro';
    public const STAGE_LARVAE = 'larvae';
    public const STAGE_PUPA = 'pupa';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_HARVESTED = 'harvested';
    public const STATUS_CULLED = 'culled';
    public const STATUS_COMPLETED = 'completed';

    public const PUPA_QUALITY_HIGH = 'high';
    public const PUPA_QUALITY_MEDIUM = 'medium';
    public const PUPA_QUALITY_LOW = 'low';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'egg_date' => 'date',
            'stage_started_at' => 'date',
            'expected_harvest_date' => 'date',
            'last_egg_harvest_at' => 'date',
            'next_egg_harvest_at' => 'date',
            'watering_dates' => 'array',
            'feeding_dates' => 'array',
            'fertilization_dates' => 'array',
            'actual_boxes' => 'integer',
            'egg_harvest_count' => 'integer',
            'grams_per_box' => 'integer',
            'pupa_weight_grams' => 'integer',
            'harvested_larvae_kg' => 'decimal:2',
            'frass_kg' => 'decimal:2',
            'telegram_message_id' => 'integer',
        ];
    }

    public static function stageLabels(): array
    {
        return [
            self::STAGE_BEETLE => 'سوسک مولد',
            self::STAGE_EGG_MICRO => 'تخم و ریزلارو',
            self::STAGE_LARVAE => 'لارو در حال رشد',
            self::STAGE_PUPA => 'شفیره',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_ACTIVE => 'فعال',
            self::STATUS_HARVESTED => 'برداشت‌شده',
            self::STATUS_CULLED => 'خارج‌شده از چرخه',
            self::STATUS_COMPLETED => 'تکمیل‌شده',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeBreeders(Builder $query): Builder
    {
        return $query->where('stage', self::STAGE_BEETLE);
    }

    public function daysInCurrentStage(?Carbon $referenceDate = null): int
    {
        $start = $this->stage_started_at ?? $this->egg_date;
        if (! $start) {
            return 0;
        }

        $ref = ($referenceDate ?? JalaliHelper::today())->copy()->startOfDay();

        return max(0, (int) $start->copy()->startOfDay()->diffInDays($ref, false));
    }

    public function daysSinceEggDate(?Carbon $referenceDate = null): int
    {
        $start = $this->egg_date ?? $this->stage_started_at;
        if (! $start) {
            return 0;
        }

        $ref = ($referenceDate ?? JalaliHelper::today())->copy()->startOfDay();

        return max(0, (int) $start->copy()->startOfDay()->diffInDays($ref, false));
    }

    public function parentBatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_batch_id');
    }

    public function childBatches(): HasMany
    {
        return $this->hasMany(self::class, 'parent_batch_id');
    }

    public function sourceBatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_batch_id');
    }

    public function derivedBatches(): HasMany
    {
        return $this->hasMany(self::class, 'source_batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function calculateDates($type = null, $start_at = null, $period = 6, $interval = 3): array
    {
        $addWeeks = match ($type) {
            'water' => 2,
            'feed' => 4,
            'fertilize' => 6,
            default => 0,
        };
        $dates = [];
        $start_at = $start_at ?? now();
        for ($i = 0; $i < $period; $i++) {
            $dates[] = ['date' => Carbon::parse($start_at)->addWeeks($addWeeks)->addDays($i * $interval)];
        }

        return $dates;
    }
}
