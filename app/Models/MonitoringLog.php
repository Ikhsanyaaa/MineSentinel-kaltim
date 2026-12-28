<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoringLog extends Model
{
    protected $fillable = [
        'zone_id',
        'water_ph',
        'tss_level',
        'recorded_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'water_ph' => 'float',
            'recorded_at' => 'date',
        ];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(MiningZone::class, 'zone_id');
    }
}
