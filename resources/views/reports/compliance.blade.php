<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Kepatuhan MineSentinel Kaltim</title>
    <style>
        @page { margin: 28px 32px 42px; }
        body { color: #111827; font-family: DejaVu Sans, sans-serif; font-size: 9px; }
        h1 { margin: 0 0 5px; font-size: 17px; }
        h2 { margin: 20px 0 8px; font-size: 12px; }
        p { margin: 3px 0; }
        .muted { color: #4b5563; }
        .metadata { margin: 12px 0 16px; padding: 9px 11px; background: #f3f4f6; border: 1px solid #d1d5db; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { padding: 6px 7px; border: 1px solid #9ca3af; text-align: left; vertical-align: top; }
        th { background: #e5e7eb; font-weight: bold; }
        .number { text-align: right; white-space: nowrap; }
        .status { text-transform: capitalize; }
        .disclaimer { position: fixed; right: 0; bottom: -24px; left: 0; padding-top: 8px; border-top: 1px solid #9ca3af; color: #4b5563; font-size: 8px; text-align: center; }
    </style>
</head>
<body>
    <h1>Laporan Kepatuhan Lingkungan &amp; Tren Vegetasi (NDVI) — MineSentinel Kaltim</h1>
    <p class="muted">Ringkasan pemantauan geospasial kawasan Kalimantan Timur</p>

    <div class="metadata">
        <p><strong>Tahun Laporan:</strong> {{ $year }}</p>
        <p><strong>Tanggal Cetak:</strong> {{ $printedAt->format('d-m-Y H:i') }}</p>
        <p><strong>Total Luas Area Terpantau:</strong> {{ number_format($totalArea, 2, ',', '.') }} Ha</p>
    </div>

    <h2>Ringkasan Zona &amp; Tren Vegetasi</h2>
    <table>
        <thead>
            <tr>
                <th>Nama Zona</th>
                <th>Kategori</th>
                <th class="number">Luas (Ha)</th>
                <th class="number">NDVI Jan</th>
                <th class="number">NDVI Jun</th>
                <th class="number">NDVI Des</th>
                <th class="number">Rata-rata Tahunan</th>
                <th>Status Kepatuhan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($zones as $zone)
                <tr>
                    <td>{{ $zone->name }}</td>
                    <td>{{ str_replace('_', ' ', $zone->category) }}</td>
                    <td class="number">{{ number_format($zone->area_hectares, 2, ',', '.') }}</td>
                    <td class="number">{{ number_format($zone->ndviHistory->firstWhere('month', 1)->ndvi_score, 2, ',', '.') }}</td>
                    <td class="number">{{ number_format($zone->ndviHistory->firstWhere('month', 6)->ndvi_score, 2, ',', '.') }}</td>
                    <td class="number">{{ number_format($zone->ndviHistory->firstWhere('month', 12)->ndvi_score, 2, ',', '.') }}</td>
                    <td class="number">{{ number_format($zone->ndviHistory->avg('ndvi_score'), 2, ',', '.') }}</td>
                    <td class="status">{{ $zone->compliance_status }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Log Kualitas Air Terbaru</h2>
    <table>
        <thead>
            <tr>
                <th>Nama Zona</th>
                <th>Tanggal</th>
                <th class="number">pH</th>
                <th class="number">TSS (mg/L)</th>
                <th>Catatan Inspektur</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($zones as $zone)
                @foreach ($zone->monitoringLogs as $log)
                    <tr>
                        <td>{{ $zone->name }}</td>
                        <td>{{ $log->recorded_at->format('d-m-Y') }}</td>
                        <td class="number">{{ number_format($log->water_ph, 2, ',', '.') }}</td>
                        <td class="number">{{ $log->tss_level }}</td>
                        <td>{{ $log->notes ?: '—' }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    <div class="disclaimer">Dokumen ini dihasilkan otomatis dari sistem prototipe MineSentinel Kaltim menggunakan citra satelit publik &amp; data atribut simulasi.</div>
</body>
</html>
