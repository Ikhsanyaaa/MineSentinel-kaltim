<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>MineSentinel Kaltim | Geospatial Command Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        html, body { height: 100%; margin: 0; }
        .leaflet-container { background: #0f172a; font-family: inherit; }
        .leaflet-control-layers, .leaflet-bar a { background: #1e293b; color: #e2e8f0; border-color: #475569; }
        .leaflet-control-layers-expanded { padding: 10px 12px; }
        .leaflet-control-layers-separator { border-top-color: #475569; }
        .leaflet-control-attribution { background: rgb(15 23 42 / .75) !important; color: #cbd5e1 !important; }
        .leaflet-control-attribution a { color: #6ee7b7 !important; }
        input[type="range"] { accent-color: #34d399; }
        #timeline { width: min(420px, calc(100% - 1rem)); min-width: 0; }
        @media (max-width: 900px) {
            #detail-panel { position: absolute; inset: 56px 0 0 auto; z-index: 700; width: min(20rem, 88vw); box-shadow: -16px 0 35px rgb(0 0 0 / .4); }
        }
        @media (max-width: 640px) {
            #sidebar { width: 13rem; padding: .75rem; }
            #timeline { width: calc(100% - 1rem); bottom: 1rem; gap: .55rem; padding: .7rem; }
            #timeline .timeline-title { display: none; }
            #timeline input { min-width: 4rem; }
            #brand-subtitle { display: none; }
        }
    </style>
</head>
<body class="h-screen overflow-hidden flex flex-col bg-slate-900 text-slate-100">
    <header class="h-14 shrink-0 border-b border-slate-700 bg-slate-800/95 px-4 flex items-center justify-between z-[800]">
        <div class="flex items-center gap-3 min-w-0">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 font-bold">M</span>
                <h1 class="text-emerald-400 font-bold tracking-tight whitespace-nowrap">MineSentinel Kaltim</h1>
            </div>
            <span id="brand-subtitle" class="rounded-full border border-slate-600 px-2.5 py-1 text-[10px] uppercase tracking-wider text-slate-400">Citra Publik &amp; Data Simulasi</span>
        </div>
        <div class="flex items-center gap-3">
            <label for="year-select" class="sr-only">Pilih tahun</label>
            <select id="year-select" class="rounded-lg border border-slate-600 bg-slate-900 px-3 py-2 text-sm text-slate-100 focus:border-emerald-400 focus:outline-none">
                @for ($year = 2026; $year >= 2017; $year--)
                    <option value="{{ $year }}">Tahun {{ $year }}</option>
                @endfor
            </select>
            <a id="export-link" href="{{ url('/reports/export-pdf?year=2026') }}" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-emerald-500">
                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v4h14v-4"/></svg>
                <span class="hidden sm:inline">Export PDF</span><span class="sm:hidden">PDF</span>
            </a>
        </div>
    </header>

    <main class="flex min-h-0 flex-1">
        <aside id="sidebar" class="z-[600] w-72 shrink-0 overflow-y-auto border-r border-slate-700 bg-slate-800 p-4 flex flex-col gap-4">
            <section>
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-xs font-bold uppercase tracking-[.16em] text-slate-400">Ringkasan Area</h2>
                    <span id="active-month-small" class="text-[11px] text-emerald-400">Januari 2026</span>
                </div>
                <div class="grid gap-2.5">
                    <article class="rounded-xl border border-slate-700 bg-slate-900/70 p-3">
                        <p class="text-[11px] text-slate-400">Total Area Terpantau</p>
                        <p class="mt-1 text-2xl font-semibold tracking-tight"><span id="kpi-area">--</span> <span class="text-xs font-medium text-slate-500">Ha</span></p>
                    </article>
                    <article class="rounded-xl border border-slate-700 bg-slate-900/70 p-3">
                        <p class="text-[11px] text-slate-400">Rata-rata NDVI Bulan Ini</p>
                        <p class="mt-1 text-2xl font-semibold tracking-tight"><span id="kpi-ndvi">--</span> <span id="kpi-ndvi-label" class="text-xs font-medium text-slate-500">/ 1.00</span></p>
                    </article>
                    <article class="rounded-xl border border-rose-500/25 bg-rose-500/5 p-3">
                        <p class="text-[11px] text-slate-400">Zona Kritis <span class="text-slate-500">(NDVI &lt; 0.25)</span></p>
                        <p class="mt-1 text-2xl font-semibold tracking-tight text-rose-300"><span id="kpi-critical">--</span> <span class="text-xs font-medium text-slate-500">zona</span></p>
                    </article>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-xs font-bold uppercase tracking-[.16em] text-slate-400">Filter Layer</h2>
                <div class="space-y-2 text-sm">
                    @foreach ([
                        'open_pit' => ['Open Pit', '#f97316'],
                        'reclamation' => ['Reklamasi', '#22c55e'],
                        'void_water' => ['Void / Settling Pond', '#dc2626'],
                        'disposal' => ['Disposal', '#eab308'],
                    ] as $category => [$label, $color])
                        <label class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 hover:bg-slate-700/60">
                            <input class="category-filter h-4 w-4 rounded border-slate-500 bg-slate-900 text-emerald-500 focus:ring-emerald-500" type="checkbox" value="{{ $category }}" checked>
                            <span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $color }}"></span>
                            <span class="text-slate-200">{{ $label }}</span>
                        </label>
                    @endforeach
                    <label class="flex cursor-pointer items-center gap-2.5 rounded-lg border-t border-slate-700 px-2 pt-3 hover:bg-slate-700/60">
                        <input id="buffer-toggle" class="h-4 w-4 rounded border-slate-500 bg-slate-900 text-emerald-500 focus:ring-emerald-500" type="checkbox" checked>
                        <span class="text-slate-200">Tampilkan Buffer Zone 500m</span>
                    </label>
                </div>
            </section>

            <section>
                <div class="mb-2 flex items-center justify-between">
                    <label for="ndvi-opacity-slider" class="text-xs font-bold uppercase tracking-[.12em] text-slate-400">Opasitas Layer NDVI</label>
                    <span id="ndvi-opacity-value" class="text-xs font-semibold text-emerald-300">72%</span>
                </div>
                <input id="ndvi-opacity-slider" class="w-full cursor-pointer" type="range" min="0" max="100" value="72" aria-label="Atur opasitas raster NDVI">
                <div class="mt-1 flex justify-between text-[10px] text-slate-500"><span>Transparan</span><span>Penuh</span></div>
            </section>

            <section>
                <label class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-slate-700 px-2.5 py-2 text-sm text-slate-200">
                    <input id="historical-image-toggle" class="h-4 w-4 rounded border-slate-500 bg-slate-900 text-emerald-500 focus:ring-emerald-500" type="checkbox">
                    <span>Tampilkan Citra Komposit Tahun/Bulan</span>
                </label>
            </section>

            <section>
                <h2 class="mb-3 text-xs font-bold uppercase tracking-[.16em] text-slate-400">Skala NDVI</h2>
                <div class="space-y-2 text-xs">
                    @foreach ([
                        ['#15803d', '≥ 0.60', 'Vegetasi rapat'],
                        ['#22c55e', '0.40 – 0.59', 'Vegetasi sedang'],
                        ['#eab308', '0.25 – 0.39', 'Vegetasi jarang'],
                        ['#f97316', '0.10 – 0.24', 'Bukaan lahan'],
                        ['#dc2626', '< 0.10', 'Gundul kritis / void'],
                    ] as [$color, $range, $description])
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-sm" style="background: {{ $color }}"></span>
                            <span class="w-20 text-slate-300">{{ $range }}</span>
                            <span class="text-slate-500">{{ $description }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="min-h-0">
                <h2 class="mb-2 text-xs font-bold uppercase tracking-[.16em] text-slate-400">Lokasi Zona</h2>
                <div id="zone-shortcuts" class="space-y-1">
                    @foreach ($zones as $zone)
                        <button type="button" data-zone-id="{{ $zone->id }}" class="zone-shortcut w-full truncate rounded-lg px-2.5 py-2 text-left text-xs text-slate-300 transition hover:bg-slate-700 hover:text-white">
                            {{ $zone->name }}
                        </button>
                    @endforeach
                </div>
            </section>

            <p class="mt-auto border-t border-slate-700 pt-3 text-[10px] leading-relaxed text-slate-500">Citra Esri publik dan konteks sungai/pemukiman dari OSM. Raster NDVI 2017–2026 dalam mode default adalah data sintetis untuk demonstrasi, bukan bukti penginderaan jarak jauh aktual.</p>
        </aside>

        <section class="relative min-w-0 flex-1">
            <div id="map" class="z-0 h-full w-full"></div>
            <div id="loading-state" class="absolute left-1/2 top-4 z-[500] -translate-x-1/2 rounded-lg border border-slate-600 bg-slate-900/90 px-4 py-2 text-sm text-slate-300 shadow-lg">Memuat data zona…</div>
            <div id="error-state" class="absolute left-1/2 top-4 z-[500] hidden -translate-x-1/2 rounded-lg border border-rose-500/50 bg-slate-900/95 px-4 py-2 text-sm text-rose-200 shadow-lg" role="alert"></div>

            <div id="timeline" class="absolute bottom-6 left-1/2 z-[750] flex -translate-x-1/2 items-center gap-4 rounded-xl border border-slate-700 bg-slate-900/90 px-5 py-3 shadow-2xl backdrop-blur">
                <button id="play-toggle" type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-600 text-white transition hover:bg-emerald-500" aria-label="Putar animasi NDVI">
                    <svg id="play-icon" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                    <svg id="pause-icon" class="hidden h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>
                </button>
                <div class="min-w-0 flex-1">
                    <div class="timeline-title mb-1 flex items-center justify-between">
                        <span class="text-[10px] font-semibold uppercase tracking-[.14em] text-slate-500">Linimasa Vegetasi</span>
                        <span id="month-label" class="text-xs font-semibold text-emerald-300">Januari 2026</span>
                    </div>
                    <input id="month-slider" class="w-full cursor-pointer" type="range" min="1" max="12" value="1" aria-label="Pilih bulan NDVI">
                    <div class="mt-0.5 flex justify-between text-[9px] text-slate-500"><span>Jan</span><span>Mar</span><span>Mei</span><span>Jul</span><span>Sep</span><span>Nov</span><span>Des</span></div>
                </div>
            </div>
        </section>

        <aside id="detail-panel" class="hidden w-80 shrink-0 overflow-y-auto border-l border-slate-700 bg-slate-800 p-4">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-[.16em] text-emerald-400">Detail Zona</p>
                    <h2 id="detail-name" class="mt-1 text-lg font-semibold leading-tight text-white"></h2>
                </div>
                <button id="close-detail" type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-700 hover:text-white" aria-label="Tutup panel detail">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 6-12 12M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <span id="detail-category" class="rounded-md border border-slate-600 bg-slate-900 px-2 py-1 text-[10px] uppercase tracking-wider text-slate-300"></span>
                <span id="detail-compliance" class="rounded-md px-2 py-1 text-[10px] font-semibold"></span>
                <span id="detail-area" class="text-xs text-slate-400"></span>
            </div>
            <section class="mb-4 rounded-xl border border-slate-700 bg-slate-900/70 p-3">
                <div class="flex items-end justify-between">
                    <div>
                        <p class="text-[10px] uppercase tracking-wider text-slate-500">NDVI Bulan Aktif</p>
                        <p id="detail-ndvi" class="mt-1 text-3xl font-bold text-white">--</p>
                    </div>
                    <div class="max-w-[145px] text-right">
                        <p class="text-[9px] uppercase tracking-wider text-slate-500">Perubahan vs Bulan Lalu</p>
                        <p id="detail-mom" class="mt-1 text-[11px] leading-snug text-slate-400"></p>
                        <span id="detail-change-status" class="mt-1 inline-block rounded-md bg-slate-700 px-1.5 py-0.5 text-[9px] font-semibold text-slate-300"></span>
                    </div>
                </div>
            </section>
            <section class="mb-4 rounded-xl border border-slate-700 bg-slate-900/60 p-3">
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-slate-200">Tren NDVI 12 Bulan</h3>
                    <span class="text-[9px] text-slate-500">Target reklamasi 0.50</span>
                </div>
                <div class="h-40"><canvas id="ndvi-chart" aria-label="Grafik tren NDVI zona" role="img"></canvas></div>
            </section>
            <section>
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-slate-200">Kualitas Air</h3>
                    <span class="text-[9px] text-slate-500">3 pengukuran terbaru</span>
                </div>
                <div id="water-logs" class="space-y-2"></div>
            </section>
        </aside>
    </main>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/@turf/turf@6/turf.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
    <script>
        const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        const categoryNames = {
            open_pit: 'Open Pit',
            reclamation: 'Reklamasi',
            void_water: 'Void / Settling Pond',
            disposal: 'Disposal',
        };
        const statusNames = { compliant: 'Compliant', warning: 'Warning', critical: 'Critical' };
        const statusClasses = {
            compliant: 'bg-emerald-500/15 text-emerald-300',
            warning: 'bg-amber-500/15 text-amber-300',
            critical: 'bg-rose-500/15 text-rose-300',
        };
        const map = L.map('map').setView([-0.5500, 117.0500], 13);
        const imagery = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri',
            maxNativeZoom: 18,
            maxZoom: 21,
        }).addTo(map);
        const streets = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 21,
        });
        L.control.layers({ 'Citra Satelit Esri': imagery, 'OpenStreetMap': streets }, null, { position: 'topright' }).addTo(map);

        const layersByCategory = {};
        const detectedLayersByCategory = {};
        const contextLayers = {};
        const layersById = new Map();
        const featuresById = new Map();
        const slider = document.getElementById('month-slider');
        const panel = document.getElementById('detail-panel');
        const bufferToggle = document.getElementById('buffer-toggle');
        let bufferLayer = null;
        let selectedFeature = null;
        let ndviOverlay = null;
        let satelliteOverlay = null;
        let rasterUrlsByMonth = new Map();
        let satelliteUrlsByMonth = new Map();
        let activeMonth = 1;
        let activeYear = Number(document.getElementById('year-select').value);
        let playback = null;
        let ndviChart = null;
        let initialRasterBoundsApplied = false;

        function getNdviColor(score) {
            if (score >= 0.60) return '#15803d';
            if (score >= 0.40) return '#22c55e';
            if (score >= 0.25) return '#eab308';
            if (score >= 0.10) return '#f97316';
            return '#dc2626';
        }

        function scoreFor(feature, month = activeMonth) {
            return feature.properties.monthly_ndvi[String(month)]?.score ?? null;
        }

        function updateKpis() {
            const features = [...featuresById.values()];
            const scores = features.map(feature => scoreFor(feature)).filter(score => score !== null);
            const average = scores.length ? scores.reduce((sum, score) => sum + score, 0) / scores.length : null;
            const critical = features.filter(feature => {
                const score = scoreFor(feature);
                return score !== null && score < 0.25;
            }).length;

            document.getElementById('kpi-area').textContent = features
                .reduce((sum, feature) => sum + feature.properties.area_hectares, 0)
                .toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            document.getElementById('kpi-ndvi').textContent = average === null ? '--' : average.toFixed(2);
            document.getElementById('kpi-ndvi-label').textContent = average === null ? 'data belum tersedia' : '/ 1.00';
            document.getElementById('kpi-critical').textContent = critical;
        }

        function updateMonth() {
            activeMonth = Number(slider.value);
            const label = `${monthNames[activeMonth - 1]} ${activeYear}`;
            document.getElementById('month-label').textContent = label;
            document.getElementById('active-month-small').textContent = label;

            for (const layer of Object.values(layersByCategory)) {
                layer.eachLayer(zoneLayer => {
                    const score = scoreFor(zoneLayer.feature);
                    zoneLayer.setStyle({ fillColor: getNdviColor(score ?? -1), fillOpacity: 0 });
                });
            }

            const rasterUrl = rasterUrlsByMonth.get(`${activeYear}_${activeMonth}`);
            if (rasterUrl && ndviOverlay) ndviOverlay.setUrl(rasterUrl);
            const satelliteUrl = satelliteUrlsByMonth.get(`${activeYear}_${activeMonth}`);
            if (satelliteUrl && satelliteOverlay) satelliteOverlay.setUrl(satelliteUrl);
            updateKpis();
            if (selectedFeature) updateSelectedMetrics();
        }

        function updateSelectedMetrics() {
            const current = scoreFor(selectedFeature);
            document.getElementById('detail-ndvi').textContent = current === null ? 'N/A' : current.toFixed(2);
            document.getElementById('detail-ndvi').style.color = current === null ? '#94a3b8' : getNdviColor(current);

            const mom = document.getElementById('detail-mom');
            const changeStatus = document.getElementById('detail-change-status');
            if (activeMonth === 1) {
                mom.textContent = 'Baseline awal tahun';
                mom.className = 'max-w-[135px] text-right text-[11px] leading-snug text-slate-400';
                changeStatus.textContent = 'Baseline';
                changeStatus.className = 'mt-1 inline-block rounded-md bg-slate-700 px-1.5 py-0.5 text-[9px] font-semibold text-slate-300';
            } else {
                const previous = scoreFor(selectedFeature, activeMonth - 1);
                const delta = current === null || previous === null ? null : current - previous;
                if (delta === null) {
                    mom.textContent = 'Data bulan lalu tidak tersedia';
                    mom.className = 'max-w-[135px] text-right text-[11px] leading-snug text-slate-400';
                    changeStatus.textContent = 'Data tidak tersedia';
                    changeStatus.className = 'mt-1 inline-block rounded-md bg-slate-700 px-1.5 py-0.5 text-[9px] font-semibold text-slate-300';
                } else {
                    const sign = delta > 0 ? '+' : '';
                    const percent = previous === 0 ? '' : ` (${sign}${(delta / Math.abs(previous) * 100).toFixed(1)}% vs bln lalu)`;
                    mom.textContent = `${sign}${delta.toFixed(2)}${percent}`;
                    const stable = Math.abs(delta) < 0.01;
                    const status = stable ? 'Stabil' : delta > 0 ? 'Membaik / Reklamasi' : 'Penurunan / Indikasi Bukaan Baru';
                    const statusColor = stable
                        ? 'bg-slate-700 text-slate-300'
                        : delta > 0
                            ? 'bg-emerald-500/15 text-emerald-300'
                            : 'bg-rose-500/15 text-rose-300';
                    mom.className = `max-w-[145px] text-right text-[11px] leading-snug ${stable ? 'text-slate-300' : delta > 0 ? 'text-emerald-400' : 'text-rose-400'}`;
                    changeStatus.textContent = status;
                    changeStatus.className = `mt-1 inline-block rounded-md px-1.5 py-0.5 text-[9px] font-semibold ${statusColor}`;
                }
            }

            if (ndviChart) {
                ndviChart.data.datasets[0].pointRadius = Array.from({ length: 12 }, (_, index) => index + 1 === activeMonth ? 5 : 2);
                ndviChart.data.datasets[0].pointBackgroundColor = Array.from({ length: 12 }, (_, index) => index + 1 === activeMonth ? '#ffffff' : '#34d399');
                ndviChart.update('none');
            }
        }

        function drawBuffer(feature) {
            if (bufferLayer) {
                map.removeLayer(bufferLayer);
                bufferLayer = null;
            }
            if (!bufferToggle.checked || !feature) return;

            const buffered = turf.buffer(feature, 0.5, { units: 'kilometers' });
            if (buffered) {
                bufferLayer = L.geoJSON(buffered, {
                    style: { color: '#ef4444', weight: 2, dashArray: '6, 6', fillOpacity: 0.12 },
                    interactive: false,
                }).addTo(map);
            }
        }

        function renderLogs(logs) {
            const container = document.getElementById('water-logs');
            container.replaceChildren();
            if (!logs.length) {
                const empty = document.createElement('p');
                empty.className = 'rounded-lg border border-slate-700 bg-slate-900/50 p-3 text-xs text-slate-500';
                empty.textContent = 'Belum ada data pengukuran.';
                container.append(empty);
                return;
            }

            logs.forEach(log => {
                const item = document.createElement('article');
                item.className = 'rounded-lg border border-slate-700 bg-slate-900/60 p-3';
                const heading = document.createElement('div');
                heading.className = 'flex items-center justify-between text-xs';
                const measurements = document.createElement('span');
                measurements.className = 'font-semibold text-slate-200';
                measurements.textContent = `pH ${Number(log.water_ph).toFixed(1)} · TSS ${log.tss_level} mg/L`;
                const date = document.createElement('time');
                date.className = 'text-[10px] text-slate-500';
                date.dateTime = log.recorded_at;
                date.textContent = new Date(`${log.recorded_at}T00:00:00`).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
                heading.append(measurements, date);
                const note = document.createElement('p');
                note.className = 'mt-1.5 text-[11px] leading-relaxed text-slate-400';
                note.textContent = log.notes || 'Tidak ada catatan.';
                item.append(heading, note);
                container.append(item);
            });
        }

        function selectZone(feature, boundaryFeature = feature) {
            selectedFeature = feature;
            const properties = feature.properties;
            document.getElementById('detail-name').textContent = properties.name;
            document.getElementById('detail-category').textContent = categoryNames[properties.category] || properties.category;
            const compliance = document.getElementById('detail-compliance');
            compliance.textContent = statusNames[properties.compliance_status] || properties.compliance_status;
            compliance.className = `rounded-md px-2 py-1 text-[10px] font-semibold ${statusClasses[properties.compliance_status] || 'bg-slate-700 text-slate-300'}`;
            document.getElementById('detail-area').textContent = `${Number(properties.area_hectares).toFixed(2)} Ha`;

            renderLogs(properties.latest_logs || []);
            if (ndviChart) ndviChart.destroy();
            const scores = Array.from({ length: 12 }, (_, index) => scoreFor(feature, index + 1));
            ndviChart = new Chart(document.getElementById('ndvi-chart'), {
                type: 'line',
                data: {
                    labels: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
                    datasets: [
                        {
                            label: 'NDVI',
                            data: scores,
                            borderColor: '#34d399',
                            backgroundColor: 'rgba(52, 211, 153, .12)',
                            fill: true,
                            tension: .3,
                            pointRadius: Array.from({ length: 12 }, (_, index) => index + 1 === activeMonth ? 5 : 2),
                            pointBackgroundColor: Array.from({ length: 12 }, (_, index) => index + 1 === activeMonth ? '#ffffff' : '#34d399'),
                        },
                        {
                            label: 'Target Reklamasi',
                            data: Array(12).fill(0.50),
                            borderColor: '#a3e635',
                            borderDash: [5, 5],
                            borderWidth: 1.5,
                            pointRadius: 0,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { intersect: false, mode: 'index' },
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: context => `${context.dataset.label}: ${Number(context.parsed.y).toFixed(2)}` } },
                    },
                    scales: {
                        x: { grid: { color: 'rgba(148, 163, 184, .08)' }, ticks: { color: '#94a3b8', font: { size: 9 } } },
                        y: { min: -0.2, max: 0.8, grid: { color: 'rgba(148, 163, 184, .1)' }, ticks: { color: '#94a3b8', font: { size: 9 }, stepSize: 0.2 } },
                    },
                },
            });

            panel.classList.remove('hidden');
            drawBuffer(boundaryFeature);
            updateSelectedMetrics();
        }

        function preloadRasterOverlays(data) {
            const overlays = data.raster_overlays;
            if (!Array.isArray(data.bounds) || data.bounds.length !== 2 || !Array.isArray(overlays) || overlays.length < 12) {
                return Promise.reject(new Error('Metadata raster NDVI belum lengkap. Jalankan scripts/process_sentinel_ndvi.py terlebih dahulu.'));
            }

            const urls = new Map();
            const satelliteUrls = new Map();
            const preloadPromises = overlays.map(record => {
                if (!Number.isInteger(record.year) || !Number.isInteger(record.month) || record.month < 1 || record.month > 12 || typeof record.url !== 'string') {
                    return Promise.reject(new Error('Metadata URL raster NDVI tidak valid.'));
                }
                const url = new URL(record.url, window.location.origin).href;
                urls.set(`${record.year}_${record.month}`, url);
                let satelliteUrl = null;
                if (typeof record.satellite_url === 'string') {
                    satelliteUrl = new URL(record.satellite_url, window.location.origin).href;
                    satelliteUrls.set(`${record.year}_${record.month}`, satelliteUrl);
                }
                return Promise.all([
                    new Promise((resolve, reject) => {
                        const image = new Image();
                        image.onload = () => resolve(url);
                        image.onerror = () => reject(new Error(`Gagal memuat raster NDVI bulan ${record.month}.`));
                        image.src = url;
                    }),
                    satelliteUrl ? new Promise((resolve, reject) => {
                        const image = new Image();
                        image.onload = () => resolve(satelliteUrl);
                        image.onerror = () => reject(new Error(`Gagal memuat citra bulan ${record.month}.`));
                        image.src = satelliteUrl;
                    }) : Promise.resolve(),
                ]);
            });

            return Promise.all(preloadPromises).then(() => {
                rasterUrlsByMonth = urls;
                satelliteUrlsByMonth = satelliteUrls;
                const opacity = Number(document.getElementById('ndvi-opacity-slider').value) / 100;
                if (!ndviOverlay) {
                    ndviOverlay = L.imageOverlay(
                        urls.get(`${activeYear}_${activeMonth}`),
                        data.bounds,
                        { opacity, interactive: false, crossOrigin: false }
                    ).addTo(map);
                } else {
                    ndviOverlay.setBounds(data.bounds);
                    ndviOverlay.setUrl(urls.get(`${activeYear}_${activeMonth}`));
                    ndviOverlay.setOpacity(opacity);
                }
                const satelliteUrl = satelliteUrls.get(`${activeYear}_${activeMonth}`);
                if (satelliteUrl) {
                    if (!satelliteOverlay) {
                        satelliteOverlay = L.imageOverlay(
                            satelliteUrl,
                            data.bounds,
                            { opacity: 0.0, interactive: false, crossOrigin: false }
                        ).addTo(map);
                    } else {
                        satelliteOverlay.setBounds(data.bounds);
                        satelliteOverlay.setUrl(satelliteUrl);
                    }
                }
                if (!initialRasterBoundsApplied) {
                    map.fitBounds(data.bounds, { padding: [24, 24] });
                    initialRasterBoundsApplied = true;
                }
                updateMonth();
            });
        }

        function loadDetectedZones(url) {
            return fetch(url, { headers: { Accept: 'application/geo+json, application/json' } })
                .then(response => {
                    if (!response.ok) throw new Error(`Gagal memuat batas zona raster (HTTP ${response.status}).`);
                    return response.json();
                })
                .then(data => {
                    if (data.type !== 'FeatureCollection' || !Array.isArray(data.features)) {
                        throw new Error('Format GeoJSON deteksi zona tidak valid.');
                    }

                    Object.values(detectedLayersByCategory).forEach(layer => map.removeLayer(layer));
                    Object.keys(detectedLayersByCategory).forEach(key => delete detectedLayersByCategory[key]);
                    data.features.forEach(boundaryFeature => {
                        const category = boundaryFeature.properties.category;
                        if (!detectedLayersByCategory[category]) {
                            detectedLayersByCategory[category] = L.geoJSON(null, {
                                style: zoneFeature => ({
                                    color: zoneFeature.properties.color || ({
                                        open_pit: '#f97316',
                                        reclamation: '#22c55e',
                                        void_water: '#3b82f6',
                                    }[zoneFeature.properties.category] || '#eab308'),
                                    weight: 2,
                                    fillColor: '#ffffff',
                                    fillOpacity: 0,
                                }),
                                onEachFeature: (zoneFeature, layer) => {
                                    const sourceZone = featuresById.get(String(zoneFeature.properties.source_zone_id));
                                    if (!sourceZone) return;
                                    layer.on('click', () => {
                                        selectZone({
                                            ...sourceZone,
                                            properties: {
                                                ...sourceZone.properties,
                                                ...zoneFeature.properties,
                                                name: sourceZone.properties.name,
                                                area_hectares: sourceZone.properties.area_hectares,
                                                compliance_status: sourceZone.properties.compliance_status,
                                                monthly_ndvi: sourceZone.properties.monthly_ndvi,
                                                latest_logs: sourceZone.properties.latest_logs,
                                            },
                                        }, zoneFeature);
                                    });
                                    layersById.set(String(zoneFeature.properties.source_zone_id), layer);
                                    layer.bindTooltip(zoneFeature.properties.name, {
                                        sticky: true,
                                        className: 'bg-slate-900 text-white border-slate-600',
                                    });
                                },
                            });
                        }
                        detectedLayersByCategory[category].addData(boundaryFeature);
                    });

                    document.querySelectorAll('.category-filter').forEach(checkbox => {
                        const layer = detectedLayersByCategory[checkbox.value];
                        if (layer && checkbox.checked) map.addLayer(layer);
                    });
                    Object.values(detectedLayersByCategory).forEach(layer => layer.bringToFront());
                });
        }

        function loadContextFeatures(url) {
                return fetch(url, { headers: { Accept: 'application/geo+json, application/json' } })
                    .then(response => {
                        if (!response.ok) throw new Error(`Gagal memuat lapisan sungai/pemukiman (HTTP ${response.status}).`);
                        return response.json();
                    })
                    .then(data => {
                        if (data.type !== 'FeatureCollection' || !Array.isArray(data.features)) {
                            throw new Error('Format GeoJSON konteks OSM tidak valid.');
                        }

                        Object.values(contextLayers).forEach(layer => map.removeLayer(layer));
                        Object.keys(contextLayers).forEach(key => delete contextLayers[key]);

                        data.features.forEach(feature => {
                            const category = feature.properties.category;
                            if (!contextLayers[category]) {
                                contextLayers[category] = L.geoJSON(null, {
                                    pointToLayer: (pointFeature, latlng) => L.circleMarker(latlng, {
                                        radius: category === 'mine_osm' ? 6 : 5,
                                        color: category === 'water_osm' ? '#60a5fa' : category === 'settlement_osm' ? '#facc15' : '#fb7185',
                                        weight: 1,
                                        fillColor: category === 'water_osm' ? '#2563eb' : category === 'settlement_osm' ? '#facc15' : '#ef4444',
                                        fillOpacity: category === 'mine_osm' ? 0.35 : 0.75,
                                    }),
                                    style: zoneFeature => ({
                                        color: zoneFeature.properties.category === 'water_osm' ? '#3b82f6'
                                            : zoneFeature.properties.category === 'mine_osm' ? '#ef4444' : '#facc15',
                                        weight: zoneFeature.properties.category === 'water_osm' ? 4 : 2,
                                        fillColor: '#ef4444',
                                        fillOpacity: zoneFeature.properties.category === 'mine_osm' ? 0.12 : 0,
                                    }),
                                    onEachFeature: (zoneFeature, layer) => {
                                        layer.bindTooltip(zoneFeature.properties.name || category, {
                                            sticky: true,
                                            className: 'bg-slate-900 text-white border-slate-600',
                                        });
                                    },
                                });
                            }
                            contextLayers[category].addData(feature);
                        });

                        contextLayers.mine_osm && map.addLayer(contextLayers.mine_osm);
                        contextLayers.water_osm && map.addLayer(contextLayers.water_osm);
                        contextLayers.settlement_osm && map.addLayer(contextLayers.settlement_osm);
                        Object.values(contextLayers).forEach(layer => layer.bringToFront());
                    });
        }

        function loadZones(year) {
            document.getElementById('loading-state').classList.remove('hidden');
            document.getElementById('error-state').classList.add('hidden');
            return fetch(`/api/zones/geojson?year=${encodeURIComponent(year)}`, { headers: { Accept: 'application/json' } })
                .then(response => {
                    if (!response.ok) throw new Error(`Gagal memuat zona (HTTP ${response.status}).`);
                    return response.json();
                })
                .then(data => {
                    if (data.type !== 'FeatureCollection' || !Array.isArray(data.features)) {
                        throw new Error('Format data zona tidak valid.');
                    }
                    Object.values(layersByCategory).forEach(layer => map.removeLayer(layer));
                    Object.keys(layersByCategory).forEach(key => delete layersByCategory[key]);
                    Object.values(detectedLayersByCategory).forEach(layer => map.removeLayer(layer));
                    Object.keys(detectedLayersByCategory).forEach(key => delete detectedLayersByCategory[key]);
                    layersById.clear();
                    featuresById.clear();
                    selectedFeature = null;
                    if (ndviChart) {
                        ndviChart.destroy();
                        ndviChart = null;
                    }
                    panel.classList.add('hidden');
                    drawBuffer(null);
                    activeYear = Number(data.year);
                    document.getElementById('export-link').href = `/reports/export-pdf?year=${encodeURIComponent(activeYear)}`;

                    data.features.forEach(feature => {
                        const id = String(feature.properties.id);
                        featuresById.set(id, feature);
                        const category = feature.properties.category;
                        if (!layersByCategory[category]) {
                            layersByCategory[category] = L.geoJSON(null, {
                                style: zoneFeature => {
                                    const colors = {
                                        open_pit: '#f97316',
                                        reclamation: '#22c55e',
                                        void_water: '#3b82f6',
                                        disposal: '#eab308',
                                    };
                                    return {
                                        color: colors[zoneFeature.properties.category] || '#34d399',
                                        weight: 1.5,
                                        fillColor: '#ffffff',
                                        fillOpacity: 0,
                                    };
                                },
                                onEachFeature: (zoneFeature, layer) => {
                                    const zoneId = String(zoneFeature.properties.id);
                                    layersById.set(zoneId, layer);
                                    layer.on('click', () => selectZone(zoneFeature));
                                    layer.bindTooltip(zoneFeature.properties.name, { sticky: true, className: 'bg-slate-900 text-white border-slate-600' });
                                },
                            });
                        }
                        layersByCategory[category].addData(feature);
                    });

                    updateMonth();
                    const detectedUrl = data.detected_zones_by_year?.[String(activeYear)]
                        || data.detected_zones_url;
                    return Promise.all([
                        preloadRasterOverlays(data),
                        loadDetectedZones(detectedUrl),
                        loadContextFeatures(data.context_features_url),
                    ]).then(() => {
                        document.getElementById('loading-state').classList.add('hidden');
                    });
                })
                .catch(error => {
                    document.getElementById('loading-state').classList.add('hidden');
                    const errorState = document.getElementById('error-state');
                    errorState.textContent = error.message;
                    errorState.classList.remove('hidden');
                    throw error;
                });
        }

        slider.addEventListener('input', updateMonth);
        document.querySelectorAll('.category-filter').forEach(checkbox => {
            checkbox.addEventListener('change', () => {
                [layersByCategory[checkbox.value], detectedLayersByCategory[checkbox.value]]
                    .filter(Boolean)
                    .forEach(layer => {
                        if (checkbox.checked) map.addLayer(layer);
                        else map.removeLayer(layer);
                    });
            });
        });
        document.getElementById('ndvi-opacity-slider').addEventListener('input', event => {
            const opacity = Number(event.currentTarget.value) / 100;
            document.getElementById('ndvi-opacity-value').textContent = `${event.currentTarget.value}%`;
            if (ndviOverlay) ndviOverlay.setOpacity(opacity);
        });
        document.getElementById('historical-image-toggle').addEventListener('change', event => {
            if (satelliteOverlay) satelliteOverlay.setOpacity(event.currentTarget.checked ? 0.82 : 0);
        });
        bufferToggle.addEventListener('change', () => {
            if (selectedFeature) drawBuffer(selectedFeature);
        });
        document.getElementById('close-detail').addEventListener('click', () => {
            panel.classList.add('hidden');
            selectedFeature = null;
            if (bufferLayer) {
                map.removeLayer(bufferLayer);
                bufferLayer = null;
            }
        });
        document.getElementById('play-toggle').addEventListener('click', event => {
            const button = event.currentTarget;
            if (playback) {
                window.clearInterval(playback);
                playback = null;
            } else {
                playback = window.setInterval(() => {
                    slider.value = String(Number(slider.value) % 12 + 1);
                    updateMonth();
                }, 1200);
            }
            document.getElementById('play-icon').classList.toggle('hidden', Boolean(playback));
            document.getElementById('pause-icon').classList.toggle('hidden', !playback);
            button.setAttribute('aria-label', playback ? 'Jeda animasi NDVI' : 'Putar animasi NDVI');
        });
        document.getElementById('year-select').addEventListener('change', event => {
            const year = Number(event.currentTarget.value);
            loadZones(year).catch(() => {});
        });
        document.querySelectorAll('.zone-shortcut').forEach(button => {
            button.addEventListener('click', () => {
                const id = button.dataset.zoneId;
                const layer = layersById.get(id);
                const sourceFeature = featuresById.get(id);
                if (!layer || !sourceFeature) return;
                const boundaryFeature = layer.feature;
                const feature = boundaryFeature
                    ? {
                        ...sourceFeature,
                        properties: {
                            ...sourceFeature.properties,
                            ...boundaryFeature.properties,
                            name: sourceFeature.properties.name,
                            area_hectares: sourceFeature.properties.area_hectares,
                            compliance_status: sourceFeature.properties.compliance_status,
                            monthly_ndvi: sourceFeature.properties.monthly_ndvi,
                            latest_logs: sourceFeature.properties.latest_logs,
                        },
                    }
                    : sourceFeature;
                map.flyToBounds(layer.getBounds(), { padding: [50, 50], maxZoom: 15 });
                selectZone(feature, boundaryFeature || feature);
            });
        });

        loadZones(activeYear).catch(() => {});
        window.setTimeout(() => map.invalidateSize(), 0);
    </script>
</body>
</html>
