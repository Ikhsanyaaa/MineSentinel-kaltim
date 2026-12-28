<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ZoneNdviHistory extends Model
{
    protected $table = 'zone_ndvi_history';

    protected $fillable = [
        'zone_id',
        'year',
        'month',
        'ndvi_score',
        'vegetation_status',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'ndvi_score' => 'float',
            'recorded_at' => 'date',
        ];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(MiningZone::class, 'zone_id');
    }
}
