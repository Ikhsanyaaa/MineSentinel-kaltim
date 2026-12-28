# MineSentinel Kaltim

Web GIS demo for monthly mining-zone and vegetation monitoring in East Kalimantan. Zone attributes and NDVI/water measurements are simulated; the Esri imagery and OpenStreetMap layers are public basemaps.

## Requirements

- PHP 8.2 or newer with SQLite enabled
- Composer
- Python 3.10 or newer
- The local raster-processing packages in `scripts/requirements-remote-sensing.txt`

## Setup

```bash
composer install
php artisan migrate:fresh --seed
php artisan storage:link
pip install -r scripts/requirements-remote-sensing.txt
python scripts/process_sentinel_ndvi.py
php artisan serve
```

On Windows, activate the VS Code project environment first (`.venv\Scripts\Activate.ps1`) or run `.venv\Scripts\python.exe scripts\process_sentinel_ndvi.py`. Open `http://127.0.0.1:8000`.

The default processing mode creates deterministic, textured synthetic NDVI overlays for local interface testing across 2017–2026; these are simulated values, not observed satellite imagery. The script writes 120 monthly transparent NDVI PNG overlays and 120 monthly preview PNGs, `storage/app/public/ndvi_meta.json`, per-year raster-derived GeoJSON files, and `context_features.geojson` from OpenStreetMap. Leaflet preloads the historical images, uses year and month controls to switch them locally, and draws clickable vectorized boundaries above the overlays. The raster-opacity control compares the NDVI image with the basemap, while the historical-composite toggle enables/disables the monthly preview.

To process real Sentinel-2 SR Harmonized imagery instead, install `earthengine-api`, run `earthengine authenticate`, and either pass `--gee` to the script or set `USE_GEE = True` in it. This requires an authorized Google Earth Engine account and access to the collection.

## Features

- Esri World Imagery and OpenStreetMap basemaps, with high-zoom tile fallback
- Category filters, preloaded monthly NDVI raster playback, an adjustable raster-opacity slider, and dynamic KPIs
- Clickable raster-derived boundaries with zone detail charts and month-over-month change status
- Turf.js 500 m buffer analysis for selected raster-derived zone boundaries
- PDF compliance report at `/reports/export-pdf?year=2026`
- JSON API at `/api/zones/geojson?year=2026` (including raster bounds/URLs) and `/api/zones/{id}/logs`

The app uses Laravel 12, SQLite by default, and DomPDF. Leaflet, Turf.js, Chart.js, and Tailwind CSS are loaded from their public CDNs.

## Tests

```bash
php artisan test
```
