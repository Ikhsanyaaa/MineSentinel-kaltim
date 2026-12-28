<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MiningZone extends Model
{
    protected $fillable = [
        'name',
        'category',
        'area_hectares',
        'compliance_status',
        'geometry',
    ];

    protected function casts(): array
    {
        return [
            'area_hectares' => 'decimal:2',
            'geometry' => 'array',
        ];
    }

    public function ndviHistory(): HasMany
    {
        return $this->hasMany(ZoneNdviHistory::class, 'zone_id');
    }

    public function monitoringLogs(): HasMany
    {
        return $this->hasMany(MonitoringLog::class, 'zone_id');
    }
}
