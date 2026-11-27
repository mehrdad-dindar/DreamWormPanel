<?php

namespace App\Models;

use App\Support\JalaliHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class BreederTray extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EMPTY = 'empty';
    public const STATUS_SORTING = 'sorting';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tray_number' => 'integer',
            'egg_harvest_count' => 'integer',
            'grams_per_tray' => 'integer',
            'stocked_at' => 'date',
            'last_egg_harvest_at' => 'date',
            'next_egg_harvest_at' => 'date',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_ACTIVE => 'فعال (در حال تخم‌ریزی)',
            self::STATUS_SORTING => 'نیازمند زنده‌مرده‌گیری (سیکل ۸)',
            self::STATUS_EMPTY => 'خالی (آماده سوسک جوان)',
        ];
    }

    public function scopeInUse(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_ACTIVE, self::STATUS_SORTING]);
    }

    public function scopeEmpty(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_EMPTY);
    }

    public function scopeDueForHarvest(Builder $query, ?Carbon $date = null): Builder
    {
        $target = ($date ?? JalaliHelper::today())->toDateString();

        return $query->inUse()
            ->where('egg_harvest_count', '<', (int) config('farm.breeding.breeder_retire_after_cycle', 11))
            ->whereNotNull('next_egg_harvest_at')
            ->whereDate('next_egg_harvest_at', '<=', $target);
    }

    public function scopeNeedsSorting(Builder $query): Builder
    {
        $sortCycle = (int) config('farm.breeding.breeder_sort_after_cycle', 8);

        return $query->where('status', self::STATUS_SORTING)
            ->orWhere(function (Builder $q) use ($sortCycle) {
                $q->where('status', self::STATUS_ACTIVE)
                    ->where('egg_harvest_count', '=', $sortCycle)
                    ->where('grams_per_tray', '<', (int) config('farm.breeding.breeder_box_grams_late', 400));
            });
    }

    public function scopeNeedsRetirement(Builder $query): Builder
    {
        $retireCycle = (int) config('farm.breeding.breeder_retire_after_cycle', 11);

        return $query->inUse()->where('egg_harvest_count', '>=', $retireCycle);
    }

    public function sourcePupaBatch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'source_pupa_batch_id');
    }

    /**
     * Format tray numbers compactly in Persian (e.g. [1,2,3,4,8] => "۱ تا ۴، ۸").
     */
    public static function formatTrayNumbers(Collection|array $numbers): string
    {
        $sorted = collect($numbers)
            ->map(fn ($n) => (int) $n)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if (empty($sorted)) {
            return '—';
        }

        $ranges = [];
        $start = $sorted[0];
        $prev = $sorted[0];

        for ($i = 1, $count = count($sorted); $i < $count; $i++) {
            $curr = $sorted[$i];
            if ($curr === $prev + 1) {
                $prev = $curr;
                continue;
            }
            $ranges[] = self::formatRange($start, $prev);
            $start = $curr;
            $prev = $curr;
        }

        $ranges[] = self::formatRange($start, $prev);

        return implode('، ', $ranges);
    }

    private static function formatRange(int $start, int $end): string
    {
        if ($start === $end) {
            return JalaliHelper::toPersianDigits($start);
        }
        if ($end === $start + 1) {
            return JalaliHelper::toPersianDigits($start) . ' و ' . JalaliHelper::toPersianDigits($end);
        }

        return JalaliHelper::toPersianDigits($start) . ' تا ' . JalaliHelper::toPersianDigits($end);
    }
}
