<?php

namespace App\Models;

use App\Support\JalaliHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkShift extends Model
{
    public const TYPE_REGULAR = 'regular';
    public const TYPE_LOGISTICS = 'logistics';
    public const TYPE_TRAINEE = 'trainee';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'planned_hours' => 'decimal:1',
            'is_primary' => 'boolean',
        ];
    }

    public static function typeLabels(): array
    {
        return [
            self::TYPE_REGULAR => 'شیفت اصلی کارگاه',
            self::TYPE_LOGISTICS => 'شیفت تدارکاتی / کوتاه',
            self::TYPE_TRAINEE => 'کارآموز / هم‌شیفت',
        ];
    }

    public function scopeForDate(Builder $query, ?Carbon $date = null): Builder
    {
        $target = ($date ?? JalaliHelper::today())->toDateString();

        return $query->whereDate('shift_date', $target)
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
