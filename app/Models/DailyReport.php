<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'bran_kg' => 'decimal:2',
            'carrot_kg' => 'decimal:2',
            'carrot_pulp_kg' => 'decimal:2',
            'larvae_harvested_kg' => 'decimal:2',
            'frass_kg' => 'decimal:2',
            'temperature' => 'decimal:1',
            'humidity' => 'decimal:1',
            'telegram_message_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
