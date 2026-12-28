<?php

namespace App\Http\Controllers;

use App\Models\MiningZone;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function exportPdf(Request $request): Response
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
            ->orderBy('name')
            ->get();

        foreach ($zones as $zone) {
            if ($zone->ndviHistory->count() !== 12) {
                throw ValidationException::withMessages([
                    'year' => ["Data NDVI lengkap untuk tahun {$year} belum tersedia."],
                ]);
            }
        }

        return Pdf::loadView('reports.compliance', [
            'year' => $year,
            'printedAt' => now(),
            'zones' => $zones,
            'totalArea' => $zones->sum('area_hectares'),
        ])->setPaper('a4', 'landscape')
            ->download("Laporan_Kepatuhan_MineSentinel_{$year}.pdf");
    }
}
