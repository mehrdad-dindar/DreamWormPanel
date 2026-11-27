<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public const ITEM_BRAN = 'bran';
    public const ITEM_CARROT = 'carrot';

    public const TYPE_IN = 'in';
    public const TYPE_OUT = 'out';
    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity_kg' => 'decimal:2',
            'signed_quantity_kg' => 'decimal:2',
            'movement_date' => 'date',
        ];
    }

    public static function currentStockKg(string $item = self::ITEM_BRAN): float
    {
        return (float) static::query()
            ->where('item', $item)
            ->sum('signed_quantity_kg');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
