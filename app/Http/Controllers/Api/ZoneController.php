<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MiningZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ZoneController extends Controller
{
    public function geojson(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['sometimes', 'integer', 'between:2000,2100'],
        ]);
        $year = (int) ($validated['year'] ?? 2026);

        $zones = MiningZone::query()
            ->with([
                'ndviHistory' => fn ($query) => $query->where('year', $year)->orderBy('month'),
                'monitoringLogs' => fn ($query) => $query->orderByDesc('recorded_at')->limit(3),
            ])
            ->orderBy('id')
            ->get();

        $features = $zones->map(function (MiningZone $zone) {
            $monthlyNdvi = $zone->ndviHistory->mapWithKeys(fn ($record) => [
                (string) $record->month => [
                    'score' => (float) $record->ndvi_score,
                    'status' => $record->vegetation_status,
                ],
            ]);

            return [
                'type' => 'Feature',
                'properties' => [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'category' => $zone->category,
                    'area_hectares' => (float) $zone->area_hectares,
                    'compliance_status' => $zone->compliance_status,
                    'monthly_ndvi' => $monthlyNdvi,
                    'latest_logs' => $zone->monitoringLogs->map(fn ($log) => [
                        'water_ph' => (float) $log->water_ph,
                        'tss_level' => $log->tss_level,
                        'recorded_at' => $log->recorded_at->toDateString(),
                        'notes' => $log->notes,
                    ])->values(),
                ],
                'geometry' => $zone->geometry,
            ];
        });
        $metadataPath = storage_path('app/public/ndvi_meta.json');
        $rasterMetadata = is_file($metadataPath)
            ? json_decode((string) file_get_contents($metadataPath), true, 512, JSON_THROW_ON_ERROR)
            : [];

        if ($year !== 2026) {
            $detectedPath = storage_path("app/public/detected_zones_{$year}.geojson");
            if (is_file($detectedPath)) {
                $detected = json_decode(
                    (string) file_get_contents($detectedPath),
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
                $features = collect($detected['features'] ?? []);
            }
        }

        return response()->json([
            'type' => 'FeatureCollection',
            'year' => $year,
            'features' => $features,
            'bounds' => $rasterMetadata['bounds'] ?? null,
            'raster_overlays' => $rasterMetadata['monthly_rasters'] ?? [],
            'detected_zones_url' => $rasterMetadata['detected_zones_url'] ?? '/storage/detected_zones.geojson',
            'detected_zones_by_year' => $rasterMetadata['detected_zones_by_year'] ?? [],
            'context_features_url' => $rasterMetadata['context_features_url'] ?? '/storage/context_features.geojson',
            'start_year' => $rasterMetadata['start_year'] ?? 2026,
            'end_year' => $rasterMetadata['end_year'] ?? 2026,
        ]);
    }

    public function logs(MiningZone $zone): JsonResponse
    {
        return response()->json([
            'zone_id' => $zone->id,
            'logs' => $zone->monitoringLogs()
                ->orderByDesc('recorded_at')
                ->get(['water_ph', 'tss_level', 'recorded_at', 'notes']),
        ]);
    }
}
