<?php

namespace Database\Seeders;

use App\Models\MiningZone;
use Illuminate\Database\Seeder;

class MiningZoneSeeder extends Seeder
{
    public function run(): void
    {
        $zones = [
            [
                'name' => 'Pit Utama Blok A',
                'category' => 'open_pit',
                'area_hectares' => 45.20,
                'compliance_status' => 'critical',
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [[[117.035, -0.545], [117.043, -0.545], [117.043, -0.552], [117.035, -0.552], [117.035, -0.545]]],
                ],
                'scores' => [0.08, 0.10, 0.12, 0.09, 0.11, 0.14, 0.16, 0.13, 0.12, 0.15, 0.18, 0.16],
            ],
            [
                'name' => 'Zona Reklamasi Utara',
                'category' => 'reclamation',
                'area_hectares' => 38.75,
                'compliance_status' => 'compliant',
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [[[117.046, -0.538], [117.055, -0.538], [117.055, -0.544], [117.046, -0.544], [117.046, -0.538]]],
                ],
                'scores' => [0.26, 0.29, 0.33, 0.37, 0.41, 0.44, 0.47, 0.50, 0.53, 0.56, 0.59, 0.63],
            ],
            [
                'name' => 'Settling Pond / Void Selatan',
                'category' => 'void_water',
                'area_hectares' => 18.40,
                'compliance_status' => 'warning',
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [[[117.038, -0.555], [117.044, -0.555], [117.044, -0.560], [117.038, -0.560], [117.038, -0.555]]],
                ],
                'scores' => [-0.12, -0.10, -0.08, -0.05, -0.02, 0.00, 0.02, 0.03, 0.01, 0.04, 0.05, 0.03],
            ],
            [
                'name' => 'Area Disposal Timur',
                'category' => 'disposal',
                'area_hectares' => 29.10,
                'compliance_status' => 'warning',
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [[[117.052, -0.548], [117.060, -0.548], [117.060, -0.555], [117.052, -0.555], [117.052, -0.548]]],
                ],
                'scores' => [0.18, 0.19, 0.21, 0.23, 0.25, 0.27, 0.29, 0.30, 0.31, 0.32, 0.33, 0.34],
            ],
        ];

        $logs = [
            [
                ['water_ph' => 5.8, 'tss_level' => 210, 'recorded_at' => '2026-02-12', 'notes' => 'Limpasan pit meningkat setelah hujan.'],
                ['water_ph' => 6.1, 'tss_level' => 184, 'recorded_at' => '2026-07-18', 'notes' => 'Perlu penguatan kolam pengendap.'],
                ['water_ph' => 6.3, 'tss_level' => 156, 'recorded_at' => '2026-12-08', 'notes' => 'Inspeksi saluran dan sedimentasi dilakukan.'],
            ],
            [
                ['water_ph' => 6.8, 'tss_level' => 92, 'recorded_at' => '2026-03-14', 'notes' => 'Bibit tumbuh merata di lereng utara.'],
                ['water_ph' => 7.0, 'tss_level' => 74, 'recorded_at' => '2026-08-20', 'notes' => 'Vegetasi penutup menunjukkan perkembangan baik.'],
                ['water_ph' => 7.1, 'tss_level' => 68, 'recorded_at' => '2026-12-10', 'notes' => 'Kualitas air sesuai baku mutu.'],
            ],
            [
                ['water_ph' => 5.4, 'tss_level' => 142, 'recorded_at' => '2026-01-22', 'notes' => 'Sampel diambil di sisi barat kolam.'],
                ['water_ph' => 5.7, 'tss_level' => 126, 'recorded_at' => '2026-06-16', 'notes' => 'pH masih perlu dipantau berkala.'],
                ['water_ph' => 5.9, 'tss_level' => 118, 'recorded_at' => '2026-11-24', 'notes' => 'TSS menurun setelah perawatan inlet.'],
            ],
            [
                ['water_ph' => 6.5, 'tss_level' => 115, 'recorded_at' => '2026-04-11', 'notes' => 'Drainase disposal berfungsi normal.'],
                ['water_ph' => 6.7, 'tss_level' => 98, 'recorded_at' => '2026-09-09', 'notes' => 'Tidak ditemukan endapan di luar batas.'],
                ['water_ph' => 6.9, 'tss_level' => 86, 'recorded_at' => '2026-12-05', 'notes' => 'Inspeksi rutin selesai tanpa temuan kritis.'],
            ],
        ];

        foreach ($zones as $index => $zoneData) {
            $scores = $zoneData['scores'];
            unset($zoneData['scores']);

            $zone = MiningZone::query()->create($zoneData);

            foreach ($scores as $month => $score) {
                $zone->ndviHistory()->create([
                    'year' => 2026,
                    'month' => $month + 1,
                    'ndvi_score' => $score,
                    'vegetation_status' => $this->vegetationStatus($score),
                    'recorded_at' => sprintf('2026-%02d-15', $month + 1),
                ]);
            }

            $zone->monitoringLogs()->createMany($logs[$index]);
        }
    }

    private function vegetationStatus(float $score): string
    {
        if ($score < 0.10) {
            return 'bare_soil';
        }

        if ($score < 0.25) {
            return 'sparse';
        }

        if ($score < 0.50) {
            return 'moderate';
        }

        return 'dense';
    }
}
