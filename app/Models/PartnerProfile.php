<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerProfile extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ownership_share_pct' => 'decimal:2',
            'hourly_rate_toman' => 'integer',
            'management_allowance_toman' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
