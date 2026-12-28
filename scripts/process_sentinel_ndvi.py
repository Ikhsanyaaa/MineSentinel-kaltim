"""
Local Sentinel-2 NDVI processing for the MineSentinel Kaltim demo.

Run from the Laravel project root in the VS Code terminal:
    pip install numpy matplotlib shapely geopandas rasterio scipy
    python scripts/process_sentinel_ndvi.py

Optional real satellite mode:
    pip install earthengine-api
    earthengine authenticate
    # Set USE_GEE = True below, then run the script again.

The default mode is deterministic synthetic data. It is for local UI testing,
not a substitute for observed satellite imagery or regulatory reporting.
"""

from __future__ import annotations

import json
import math
import sys
import zipfile
from urllib.parse import urlencode
from urllib.request import Request
from datetime import date, datetime, timezone
from io import BytesIO
from pathlib import Path
from typing import Any
from urllib.request import urlopen

import matplotlib
matplotlib.use("Agg")

import geopandas as gpd
import matplotlib.image as mpimg
import numpy as np
import rasterio
from matplotlib.colors import LinearSegmentedColormap
from rasterio.features import geometry_mask, rasterize, shapes
from rasterio.transform import from_bounds
from rasterio.windows import Window, from_bounds as window_from_bounds
from rasterio.windows import transform as window_transform
from scipy import ndimage
from shapely.geometry import Polygon, mapping, shape

PROJECT_ROOT = Path(__file__).resolve().parents[1]
YEAR = 2026
START_YEAR = 2017
END_YEAR = 2026
USE_GEE = False

# A broad inland study window near Loa Janan and Tenggarong Seberang.
# GeoJSON uses [longitude, latitude]; the overlay bounds use Leaflet order.
WEST, SOUTH, EAST, NORTH = 116.99, -0.62, 117.12, -0.48
WIDTH, HEIGHT = 720, 840
RASTER_DIR = PROJECT_ROOT / "storage" / "app" / "public" / "ndvi_rasters"
PUBLIC_DIR = PROJECT_ROOT / "storage" / "app" / "public"

MONTH_NAMES = [
    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember",
]

NDVI_COLORMAP = LinearSegmentedColormap.from_list(
    "minesentinel_ndvi",
    [
        (0.00, "#dc2626"),
        (0.50, "#dc2626"),
        (0.60, "#f97316"),
        (0.70, "#eab308"),
        (0.725, "#22c55e"),
        (1.00, "#15803d"),
    ],
)

CATEGORY_INFO = {
    "open_pit": {
        "label": "Deteksi Bukaan Tambang",
        "reference_zone_id": 1,
        "compliance_status": "critical",
        "color": "#f97316",
    },
    "reclamation": {
        "label": "Deteksi Reklamasi",
        "reference_zone_id": 2,
        "compliance_status": "compliant",
        "color": "#22c55e",
    },
    "void_water": {
        "label": "Deteksi Void / Kolam",
        "reference_zone_id": 3,
        "compliance_status": "warning",
        "color": "#3b82f6",
    },
}


def build_aoi() -> Polygon:
    """Return an irregular inland study boundary, not a rectangular river mask."""
    return Polygon(
        [
            (117.004, -0.514),
            (117.021, -0.496),
            (117.046, -0.491),
            (117.070, -0.497),
            (117.095, -0.489),
            (117.113, -0.505),
            (117.118, -0.527),
            (117.112, -0.548),
            (117.119, -0.570),
            (117.102, -0.594),
            (117.079, -0.607),
            (117.055, -0.603),
            (117.031, -0.612),
            (117.012, -0.594),
            (116.998, -0.574),
            (117.006, -0.552),
        ]
    )


def correlated_noise(
    rng: np.random.Generator, height: int, width: int, sigma: float
) -> np.ndarray:
    """Create a smooth, repeatable spatial field with natural-looking texture."""
    field = ndimage.gaussian_filter(
        rng.normal(size=(height, width)), sigma=sigma, mode="reflect"
    )
    field -= field.mean()
    standard_deviation = field.std()
    if standard_deviation:
        field /= standard_deviation
    return field


def ellipse_field(
    x: np.ndarray,
    y: np.ndarray,
    centers: list[tuple[float, float, float, float]],
    noise: np.ndarray,
) -> np.ndarray:
    field = np.zeros_like(x)
    for center_x, center_y, radius_x, radius_y in centers:
        distance = ((x - center_x) / radius_x) ** 2 + (
            (y - center_y) / radius_y
        ) ** 2
        field = np.maximum(field, np.exp(-1.25 * distance))
    return field + noise * 0.055


def synthetic_monthly_data(
    transform: rasterio.Affine, aoi: Polygon, year: int = YEAR
) -> tuple[list[np.ndarray], list[np.ndarray], np.ndarray]:
    rng = np.random.default_rng(20261227 + year)
    x_values = WEST + (np.arange(WIDTH) + 0.5) * (EAST - WEST) / WIDTH
    y_values = NORTH - (np.arange(HEIGHT) + 0.5) * (NORTH - SOUTH) / HEIGHT
    x, y = np.meshgrid(x_values, y_values)

    aoi_mask = rasterize(
        [(mapping(aoi), 1)],
        out_shape=(HEIGHT, WIDTH),
        transform=transform,
        fill=0,
        dtype="uint8",
    ).astype(bool)

    texture = correlated_noise(rng, HEIGHT, WIDTH, sigma=7)
    fine_texture = correlated_noise(rng, HEIGHT, WIDTH, sigma=2)
    pit_field = ellipse_field(
        x,
        y,
        [
            (117.037, -0.548, 0.0100, 0.0075),
            (117.082, -0.535, 0.0115, 0.0080),
            (117.025, -0.572, 0.0070, 0.0090),
        ],
        texture,
    )
    reclamation_field = ellipse_field(
        x,
        y,
        [
            (117.055, -0.522, 0.0140, 0.0085),
            (117.091, -0.570, 0.0100, 0.0090),
            (117.033, -0.523, 0.0080, 0.0070),
        ],
        -texture,
    )
    water_field = ellipse_field(
        x,
        y,
        [
            (117.045, -0.567, 0.0065, 0.0048),
            (117.094, -0.550, 0.0048, 0.0040),
        ],
        fine_texture,
    )

    expansion = min(max((year - START_YEAR) / (END_YEAR - START_YEAR), 0), 1)
    open_pit = (pit_field > (0.57 - 0.08 * expansion)) & aoi_mask
    void_water = (water_field > 0.57) & aoi_mask
    reclamation = (
        (reclamation_field > 0.51) & aoi_mask & ~open_pit & ~void_water
    )
    forest = aoi_mask & ~open_pit & ~void_water & ~reclamation

    monthly_ndvi: list[np.ndarray] = []
    monthly_ndwi: list[np.ndarray] = []
    for month in range(1, 13):
        seasonal_noise = correlated_noise(
            np.random.default_rng(20261227 + month), HEIGHT, WIDTH, sigma=3
        )
        ndvi = np.full((HEIGHT, WIDTH), np.nan, dtype=np.float32)
        ndwi = np.full((HEIGHT, WIDTH), np.nan, dtype=np.float32)

        ndvi[forest] = (
            0.66 + 0.065 * texture[forest] + 0.025 * seasonal_noise[forest]
        )
        ndwi[forest] = -0.20 + 0.045 * fine_texture[forest]

        ndvi[open_pit] = (
            0.12 + 0.035 * texture[open_pit] + 0.008 * seasonal_noise[open_pit]
        )
        ndwi[open_pit] = -0.08 + 0.025 * fine_texture[open_pit]

        reclamation_score = (
            0.215
            + expansion * 0.055
            + (month - 1) * 0.022
        )
        ndvi[reclamation] = (
            reclamation_score
            + 0.055 * texture[reclamation]
            + 0.012 * seasonal_noise[reclamation]
        )
        ndwi[reclamation] = -0.12 + 0.035 * fine_texture[reclamation]

        ndvi[void_water] = -0.10 + 0.035 * fine_texture[void_water]
        ndwi[void_water] = 0.30 + 0.065 * texture[void_water]

        monthly_ndvi.append(np.clip(ndvi, -1, 1))
        monthly_ndwi.append(np.clip(ndwi, -1, 1))

    return monthly_ndvi, monthly_ndwi, aoi_mask


def fetch_gee_monthly_data(
    transform: rasterio.Affine, aoi: Polygon, year: int = YEAR
) -> tuple[list[np.ndarray], list[np.ndarray], np.ndarray]:
    """Download monthly Sentinel-2 SR NDVI/NDWI composites from Earth Engine."""
    try:
        import ee
    except ImportError as error:
        raise RuntimeError(
            "Mode GEE memerlukan earthengine-api. Jalankan "
            "`pip install earthengine-api`, lalu `earthengine authenticate`."
        ) from error

    try:
        ee.Initialize()
    except ee.EEException:
        print(
            "Autentikasi Earth Engine diperlukan. Ikuti petunjuk "
            "`earthengine authenticate` di terminal VS Code.",
            file=sys.stderr,
        )
        ee.Authenticate()
        ee.Initialize()

    aoi_ee = ee.Geometry(mapping(aoi))
    cloud_masked = (
        ee.ImageCollection("COPERNICUS/S2_SR_HARMONIZED")
        .filterBounds(aoi_ee)
        .filterDate(f"{year}-01-01", f"{year + 1}-01-01")
        .map(mask_sentinel_clouds)
    )
    monthly_ndvi: list[np.ndarray] = []
    monthly_ndwi: list[np.ndarray] = []
    aoi_mask = rasterize(
        [(mapping(aoi), 1)],
        out_shape=(HEIGHT, WIDTH),
        transform=transform,
        fill=0,
        dtype="uint8",
    ).astype(bool)

    for month in range(1, 13):
        start = date(year, month, 1)
        end = date(year + 1, 1, 1) if month == 12 else date(year, month + 1, 1)
        collection = cloud_masked.filterDate(start.isoformat(), end.isoformat())
        if collection.size().getInfo() == 0:
            raise RuntimeError(
                f"Tidak ada citra Sentinel-2 yang tersedia untuk "
                f"{MONTH_NAMES[month - 1]} {YEAR}."
            )

        composite = (
            collection.median()
            .select(["NDVI", "NDWI", "BSI"])
            .toFloat()
            .clip(aoi_ee)
        )
        params = {
            "name": f"minesentinel_{year}_{month:02d}",
            "bands": ["NDVI", "NDWI", "BSI"],
            "region": aoi_ee,
            "crs": "EPSG:4326",
            "crs_transform": [
                transform.a,
                transform.b,
                transform.c,
                transform.d,
                transform.e,
                transform.f,
            ],
            "format": "GEO_TIFF",
        }
        with urlopen(composite.getDownloadURL(params), timeout=180) as response:
            raster_bytes = response.read()

        if zipfile.is_zipfile(BytesIO(raster_bytes)):
            with zipfile.ZipFile(BytesIO(raster_bytes)) as archive:
                tif_name = next(
                    name for name in archive.namelist() if name.lower().endswith(".tif")
                )
                raster_bytes = archive.read(tif_name)

        with rasterio.io.MemoryFile(raster_bytes) as memory_file:
            with memory_file.open() as dataset:
                if dataset.count < 2:
                    raise RuntimeError(
                        f"Komposit Earth Engine bulan {month} tidak memiliki band NDVI/NDWI."
                    )
                ndvi = dataset.read(1, masked=True).filled(np.nan)
                ndwi = dataset.read(2, masked=True).filled(np.nan)
                if ndvi.shape != (HEIGHT, WIDTH) or dataset.transform != transform:
                    from rasterio.warp import Resampling, reproject

                    aligned_ndvi = np.full((HEIGHT, WIDTH), np.nan, dtype=np.float32)
                    aligned_ndwi = np.full((HEIGHT, WIDTH), np.nan, dtype=np.float32)
                    reproject(
                        source=ndvi,
                        destination=aligned_ndvi,
                        src_transform=dataset.transform,
                        src_crs=dataset.crs,
                        dst_transform=transform,
                        dst_crs="EPSG:4326",
                        src_nodata=np.nan,
                        dst_nodata=np.nan,
                        resampling=Resampling.bilinear,
                    )
                    reproject(
                        source=ndwi,
                        destination=aligned_ndwi,
                        src_transform=dataset.transform,
                        src_crs=dataset.crs,
                        dst_transform=transform,
                        dst_crs="EPSG:4326",
                        src_nodata=np.nan,
                        dst_nodata=np.nan,
                        resampling=Resampling.bilinear,
                    )
                    ndvi, ndwi = aligned_ndvi, aligned_ndwi

        monthly_ndvi.append(np.asarray(ndvi, dtype=np.float32))
        monthly_ndwi.append(np.asarray(ndwi, dtype=np.float32))

    return monthly_ndvi, monthly_ndwi, aoi_mask


def mask_sentinel_clouds(image: Any) -> Any:
    """Mask Sentinel-2 QA60 cloud bits and SCL shadow/cloud/snow classes."""
    qa60 = image.select("QA60")
    cloud_free = qa60.bitwiseAnd(1 << 10).eq(0).And(
        qa60.bitwiseAnd(1 << 11).eq(0)
    )
    scl = image.select("SCL")
    scl_clear = (
        scl.neq(0)
        .And(scl.neq(1))
        .And(scl.neq(3))
        .And(scl.neq(8))
        .And(scl.neq(9))
        .And(scl.neq(10))
        .And(scl.neq(11))
    )
    reflectance = image.select(["B2", "B3", "B4", "B8", "B11"])
    ndvi = reflectance.normalizedDifference(["B8", "B4"]).rename("NDVI")
    ndwi = reflectance.normalizedDifference(["B3", "B8"]).rename("NDWI")
    bsi = image.expression(
        "((swir + red) - (nir + blue)) / ((swir + red) + (nir + blue))",
        {
            "swir": image.select("B11"),
            "red": image.select("B4"),
            "nir": image.select("B8"),
            "blue": image.select("B2"),
        },
    ).rename("BSI")
    return image.updateMask(cloud_free.And(scl_clear)).addBands(
        [ndvi, ndwi, bsi]
    )


def monthly_statistics(
    ndvi: np.ndarray, ndwi: np.ndarray, aoi_mask: np.ndarray, pixel_area_ha: float
) -> dict[str, float]:
    valid = aoi_mask & np.isfinite(ndvi) & np.isfinite(ndwi)
    if not valid.any():
        raise RuntimeError("Komposit bulanan tidak memiliki piksel valid di area studi.")

    return {
        "mean_ndvi": round(float(np.mean(ndvi[valid])), 4),
        "median_ndvi": round(float(np.median(ndvi[valid])), 4),
        "mean_ndwi": round(float(np.mean(ndwi[valid])), 4),
        "open_pit_area_ha": round(
            float(np.count_nonzero(valid & (ndvi < 0.20)) * pixel_area_ha), 2
        ),
        "reclamation_area_ha": round(
            float(
                np.count_nonzero(
                    valid & (ndwi <= 0.1) & (ndvi >= 0.20) & (ndvi <= 0.45)
                )
                * pixel_area_ha
            ),
            2,
        ),
        "void_water_area_ha": round(
            float(np.count_nonzero(valid & (ndwi > 0.1)) * pixel_area_ha), 2
        ),
    }


def colorize_ndvi(
    ndvi: np.ndarray, ndwi: np.ndarray, aoi_mask: np.ndarray, destination: Path
) -> None:
    valid = aoi_mask & np.isfinite(ndvi) & np.isfinite(ndwi)
    safe_ndvi = np.where(valid, ndvi, 0)
    rgba = NDVI_COLORMAP(np.clip((safe_ndvi + 1) / 2, 0, 1))
    water = valid & (ndwi > 0.1)
    rgba[water, :3] = np.array([59, 130, 246]) / 255
    rgba[..., 3] = np.where(valid, 1.0, 0.0)
    destination.parent.mkdir(parents=True, exist_ok=True)
    mpimg.imsave(destination, rgba)


def polygonize_annual_composite(
    ndvi_months: list[np.ndarray],
    ndwi_months: list[np.ndarray],
    aoi_mask: np.ndarray,
    transform: rasterio.Affine,
) -> list[dict[str, Any]]:
    annual_ndvi = np.ma.median(
        np.ma.masked_invalid(np.stack(ndvi_months)), axis=0
    ).filled(np.nan)
    annual_ndwi = np.ma.median(
        np.ma.masked_invalid(np.stack(ndwi_months)), axis=0
    ).filled(np.nan)
    valid = aoi_mask & np.isfinite(annual_ndvi) & np.isfinite(annual_ndwi)

    classes = np.zeros((HEIGHT, WIDTH), dtype=np.uint8)
    classes[valid & (annual_ndwi > 0.1)] = 3
    classes[valid & (annual_ndwi <= 0.1) & (annual_ndvi < 0.20)] = 1
    classes[
        valid
        & (annual_ndwi <= 0.1)
        & (annual_ndvi >= 0.20)
        & (annual_ndvi <= 0.45)
    ] = 2

    raw_features: list[dict[str, Any]] = []
    for geometry, value in shapes(
        classes, mask=classes > 0, transform=transform, connectivity=4
    ):
        category = {1: "open_pit", 2: "reclamation", 3: "void_water"}[int(value)]
        raw_features.append(
            {"category": category, "geometry": shape(geometry)}
        )

    if not raw_features:
        raise RuntimeError("Tidak ditemukan poligon zona di komposit NDVI tahunan.")

    zones = gpd.GeoDataFrame(raw_features, geometry="geometry", crs="EPSG:4326")
    areas = zones.to_crs("EPSG:32750").geometry.area / 10_000
    zones = zones.loc[areas >= 2].copy()
    if zones.empty:
        raise RuntimeError(
            "Tidak ada poligon lebih besar dari 2 Ha; resolusi atau threshold perlu ditinjau."
        )

    zones["area_hectares"] = areas.loc[zones.index].round(2)
    zones["geometry"] = zones.geometry.simplify(0.00012, preserve_topology=True)
    zones = zones.reset_index(drop=True)

    features: list[dict[str, Any]] = []
    for index, zone in zones.iterrows():
        category = str(zone["category"])
        info = CATEGORY_INFO[category]
        geometry = zone.geometry
        left, bottom, right, top = geometry.bounds
        window = window_from_bounds(left, bottom, right, top, transform=transform)
        window = window.intersection(Window(0, 0, WIDTH, HEIGHT))
        row_start = max(0, math.floor(window.row_off))
        col_start = max(0, math.floor(window.col_off))
        row_stop = min(HEIGHT, math.ceil(window.row_off + window.height))
        col_stop = min(WIDTH, math.ceil(window.col_off + window.width))
        row_slice = slice(row_start, row_stop)
        col_slice = slice(col_start, col_stop)
        local_transform = window_transform(
            Window(
                col_start,
                row_start,
                col_stop - col_start,
                row_stop - row_start,
            ),
            transform,
        )
        inside = geometry_mask(
            [mapping(geometry)],
            out_shape=(row_stop - row_start, col_stop - col_start),
            transform=local_transform,
            invert=True,
        )
        inside &= aoi_mask[row_slice, col_slice]

        monthly_ndvi: dict[str, dict[str, Any]] = {}
        for month, (ndvi, ndwi) in enumerate(
            zip(ndvi_months, ndwi_months), start=1
        ):
            valid_scores = ndvi[row_slice, col_slice][
                inside
                & np.isfinite(ndvi[row_slice, col_slice])
                & np.isfinite(ndwi[row_slice, col_slice])
            ]
            if not valid_scores.size:
                continue
            score = round(float(np.mean(valid_scores)), 2)
            monthly_ndvi[str(month)] = {
                "score": score,
                "status": vegetation_status(score),
            }

        scores = [entry["score"] for entry in monthly_ndvi.values()]
        features.append(
            {
                "type": "Feature",
                "id": f"raster-{category}-{index + 1}",
                "properties": {
                    "id": f"raster-{category}-{index + 1}",
                    "name": f"{info['label']} {index + 1:02d}",
                    "category": category,
                    "area_hectares": float(zone["area_hectares"]),
                    "compliance_status": info["compliance_status"],
                    "source_zone_id": info["reference_zone_id"],
                    "monthly_ndvi": monthly_ndvi,
                    "mean_annual_ndvi": (
                        round(float(np.mean(scores)), 2) if scores else None
                    ),
                    "latest_logs": [],
                },
                "geometry": mapping(geometry),
            }
        )

    return features


def vegetation_status(score: float) -> str:
    if score < 0.10:
        return "bare_soil"
    if score < 0.25:
        return "sparse"
    if score < 0.50:
        return "moderate"
    return "dense"


def fetch_osm_context_features() -> dict[str, Any]:
    """Fetch settlement, river/water, quarry and industrial-mining context from OSM."""
    query = f"""
    [out:json][timeout:60];
    (
      way["landuse"="quarry"]({SOUTH},{WEST},{NORTH},{EAST});
      relation["landuse"="quarry"]({SOUTH},{WEST},{NORTH},{EAST});
      way["man_made"="spoil_heap"]({SOUTH},{WEST},{NORTH},{EAST});
      way["waterway"]({SOUTH},{WEST},{NORTH},{EAST});
      relation["waterway"]({SOUTH},{WEST},{NORTH},{EAST});
      way["natural"="water"]({SOUTH},{WEST},{NORTH},{EAST});
      relation["natural"="water"]({SOUTH},{WEST},{NORTH},{EAST});
      node["place"~"^(city|town|village|hamlet)$"]({SOUTH},{WEST},{NORTH},{EAST});
      way["place"~"^(city|town|village|hamlet)$"]({SOUTH},{WEST},{NORTH},{EAST});
    );
    out geom;
    """
    endpoints = [
        "https://overpass-api.de/api/interpreter",
        "https://overpass.kumi.systems/api/interpreter",
    ]
    for endpoint in endpoints:
        try:
            request = Request(
                endpoint,
                data=urlencode({"data": query}).encode("utf-8"),
                headers={"Content-Type": "application/x-www-form-urlencoded", "User-Agent": "MineSentinel-Kaltim/2.0"},
                method="POST",
            )
            with urlopen(request, timeout=75) as response:
                payload = json.loads(response.read().decode("utf-8"))
            break
        except Exception as error:
            payload = None
            last_error = error
    else:
        raise RuntimeError(f"Gagal mengambil konteks OSM: {last_error}")

    features: list[dict[str, Any]] = []
    for element in payload.get("elements", []):
        tags = element.get("tags", {})
        category = None
        name = tags.get("name")
        if tags.get("landuse") == "quarry" or tags.get("man_made") == "spoil_heap":
            category = "mine_osm"
            name = name or "Bukaan tambang OSM"
        elif tags.get("waterway") or tags.get("natural") == "water":
            category = "water_osm"
            name = name or "Sungai / badan air"
        elif tags.get("place"):
            category = "settlement_osm"
            name = name or tags["place"].title()

        if not category:
            continue

        geometry = None
        if element["type"] == "node":
            geometry = {
                "type": "Point",
                "coordinates": [element["lon"], element["lat"]],
            }
        elif element.get("geometry"):
            coordinates = [[point["lon"], point["lat"]] for point in element["geometry"]]
            if len(coordinates) >= 3:
                geometry = {
                    "type": "Polygon",
                    "coordinates": [coordinates + [coordinates[0]]],
                }
            elif len(coordinates) >= 2:
                geometry = {"type": "LineString", "coordinates": coordinates}

        if geometry:
            features.append(
                {
                    "type": "Feature",
                    "properties": {"name": name, "category": category},
                    "geometry": geometry,
                }
            )

    return {"type": "FeatureCollection", "source": "OpenStreetMap", "features": features}


def write_synthetic_satellite_preview(
    ndvi: np.ndarray,
    ndwi: np.ndarray,
    aoi_mask: np.ndarray,
    destination: Path,
) -> None:
    """Write a historical comparison preview in the fallback (not real satellite data)."""
    valid = aoi_mask & np.isfinite(ndvi) & np.isfinite(ndwi)
    rgb = np.zeros((*ndvi.shape, 3), dtype=np.float32)
    rgb[..., 0] = np.clip((ndvi + 0.15) * 0.48 + 0.30, 0, 1)
    rgb[..., 1] = np.clip(0.22 + ndvi * 0.75, 0, 1)
    rgb[..., 2] = np.clip(0.12 + (ndvi + 0.20) * 0.35, 0, 1)
    rgb[valid & (ndwi > 0.1)] = np.array([0.10, 0.32, 0.72])
    rgba = np.zeros((*ndvi.shape, 4), dtype=np.float32)
    rgba[..., :3] = rgb
    rgba[..., 3] = np.where(valid, 1.0, 0.0)
    mpimg.imsave(destination, rgba)


def main() -> None:
    import argparse

    parser = argparse.ArgumentParser(
        description="Build monthly local NDVI overlays and raster-derived GeoJSON."
    )
    parser.add_argument(
        "--gee",
        action="store_true",
        help="Use authenticated Sentinel-2 data instead of synthetic demo data.",
    )
    args = parser.parse_args()
    use_gee = USE_GEE or args.gee

    PUBLIC_DIR.mkdir(parents=True, exist_ok=True)
    RASTER_DIR.mkdir(parents=True, exist_ok=True)
    transform = from_bounds(WEST, SOUTH, EAST, NORTH, WIDTH, HEIGHT)
    aoi = build_aoi()

    pixel_width_m = (
        abs(transform.a) * 111_320 * math.cos(math.radians((NORTH + SOUTH) / 2))
    )
    pixel_height_m = abs(transform.e) * 110_574
    pixel_area_ha = pixel_width_m * pixel_height_m / 10_000

    monthly_rasters: list[dict[str, Any]] = []
    detected_zone_counts: dict[str, int] = {}
    for year in range(START_YEAR, END_YEAR + 1):
        if use_gee:
            print(f"Mengunduh komposit Sentinel-2 {year} dari Google Earth Engine…")
            ndvi_months, ndwi_months, aoi_mask = fetch_gee_monthly_data(
                transform, aoi, year
            )
        else:
            print(f"Membuat raster historis sintetis {year}…")
            ndvi_months, ndwi_months, aoi_mask = synthetic_monthly_data(
                transform, aoi, year
            )

        for month, (ndvi, ndwi) in enumerate(
            zip(ndvi_months, ndwi_months), start=1
        ):
            raster_path = RASTER_DIR / f"{year}_{month:02d}.png"
            preview_path = RASTER_DIR / f"{year}_{month:02d}_satellite.png"
            colorize_ndvi(ndvi, ndwi, aoi_mask, raster_path)
            write_synthetic_satellite_preview(ndvi, ndwi, aoi_mask, preview_path)
            statistics = monthly_statistics(
                ndvi, ndwi, aoi_mask, pixel_area_ha
            )
            monthly_rasters.append(
                {
                    "year": year,
                    "month": month,
                    "label": f"{MONTH_NAMES[month - 1]} {year}",
                    "url": f"/storage/ndvi_rasters/{year}_{month:02d}.png",
                    "satellite_url": (
                        f"/storage/ndvi_rasters/{year}_{month:02d}_satellite.png"
                    ),
                    "statistics": statistics,
                }
            )
            print(
                f"[{year}-{month:02d}/12] "
                f"{raster_path.relative_to(PROJECT_ROOT)}"
            )

        detected_features = polygonize_annual_composite(
            ndvi_months, ndwi_months, aoi_mask, transform
        )
        feature_collection = {
            "type": "FeatureCollection",
            "name": f"MineSentinel Kaltim detected zones {year}",
            "year": year,
            "features": detected_features,
        }
        detected_path = PUBLIC_DIR / f"detected_zones_{year}.geojson"
        detected_path.write_text(
            json.dumps(feature_collection, ensure_ascii=False, allow_nan=False),
            encoding="utf-8",
        )
        detected_zone_counts[str(year)] = len(detected_features)

    latest_detected_features = detected_zone_counts[str(END_YEAR)]
    feature_collection_latest = json.loads(
        (PUBLIC_DIR / f"detected_zones_{END_YEAR}.geojson").read_text(
            encoding="utf-8"
        )
    )
    (PUBLIC_DIR / "detected_zones.geojson").write_text(
        json.dumps(feature_collection_latest, ensure_ascii=False, allow_nan=False),
        encoding="utf-8",
    )

    try:
        context_features = fetch_osm_context_features()
        print(
            f"Konteks OSM diperoleh: "
            f"{len(context_features['features'])} fitur."
        )
    except Exception as error:
        print(f"Peringatan OSM: {error}", file=sys.stderr)
        context_features = {
            "type": "FeatureCollection",
            "source": "OpenStreetMap",
            "features": [],
            "error": str(error),
        }
    context_path = PUBLIC_DIR / "context_features.geojson"
    context_path.write_text(
        json.dumps(context_features, ensure_ascii=False, allow_nan=False),
        encoding="utf-8",
    )

    metadata = {
        "year": END_YEAR,
        "start_year": START_YEAR,
        "end_year": END_YEAR,
        "source": "Sentinel-2 SR Harmonized" if use_gee else "synthetic_local",
        "crs": "EPSG:4326",
        "bounds": [[SOUTH, WEST], [NORTH, EAST]],
        "aoi_geojson": mapping(aoi),
        "generated_at_utc": datetime.now(timezone.utc).isoformat(),
        "monthly_rasters": monthly_rasters,
        "detected_zones_url": "/storage/detected_zones.geojson",
        "context_features_url": "/storage/context_features.geojson",
        "detected_zones_by_year": {
            str(year): f"/storage/detected_zones_{year}.geojson"
            for year in range(START_YEAR, END_YEAR + 1)
        },
        "detected_zone_count": latest_detected_features,
        "disclaimer": (
            "Raster sintetis lokal untuk demonstrasi."
            if not use_gee
            else "Komposit Sentinel-2 SR Harmonized; verifikasi diperlukan sebelum pelaporan."
        ),
    }
    metadata_path = PUBLIC_DIR / "ndvi_meta.json"
    metadata_path.write_text(
        json.dumps(metadata, ensure_ascii=False, indent=2, allow_nan=False),
        encoding="utf-8",
    )

    print(
        f"Selesai: {len(monthly_rasters)} PNG, "
        f"{len(detected_features)} poligon terdeteksi, "
        f"metadata {metadata_path.relative_to(PROJECT_ROOT)}."
    )


if __name__ == "__main__":
    main()
