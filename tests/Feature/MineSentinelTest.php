<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MineSentinelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_home_page_renders_the_command_center(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('MineSentinel Kaltim')
            ->assertSee('Citra Publik &amp; Data Simulasi', false);
    }

    public function test_geojson_includes_all_months_and_recent_water_logs(): void
    {
        $response = $this->getJson('/api/zones/geojson?year=2026')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonPath('year', 2026)
            ->assertJsonPath('bounds.0.0', -0.62)
            ->assertJsonCount(120, 'raster_overlays')
            ->assertJsonCount(4, 'features')
            ->assertJsonCount(12, 'features.0.properties.monthly_ndvi')
            ->assertJsonCount(3, 'features.0.properties.latest_logs');

        $response->assertJsonPath('features.1.properties.monthly_ndvi.12.score', 0.63);
        $response->assertJsonPath('features.1.geometry.type', 'Polygon');
    }

    public function test_logs_endpoint_and_pdf_export_are_available(): void
    {
        $this->getJson('/api/zones/1/logs')
            ->assertOk()
            ->assertJsonPath('zone_id', 1)
            ->assertJsonCount(3, 'logs');

        $this->get('/reports/export-pdf?year=2026')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('Laporan_Kepatuhan_MineSentinel_2026.pdf');
    }

    public function test_geojson_rejects_invalid_year_values(): void
    {
        $this->getJson('/api/zones/geojson?year=not-a-year')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('year');
    }
}
