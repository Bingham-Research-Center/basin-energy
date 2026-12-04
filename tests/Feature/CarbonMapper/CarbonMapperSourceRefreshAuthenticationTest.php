<?php

namespace Tests\Feature\CarbonMapper;

use App\Models\CarbonMapperSourceMeasurement;
use App\Services\CarbonMapperAuthService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CarbonMapperSourceRefreshAuthenticationTest extends TestCase
{
    public function test_refresh_command_retries_after_401(): void
    {
        $auth = Mockery::mock(CarbonMapperAuthService::class);

        $auth->shouldReceive('getAccessToken')
            ->once()
            ->andReturn('expired-token');

        $auth->shouldReceive('refreshAccessToken')
            ->once()
            ->with('expired-token')
            ->andReturn('renewed-token');

        $this->app->instance(CarbonMapperAuthService::class, $auth);

        Http::fake(function ($request) {
            if ($request->hasHeader('Authorization', 'Bearer expired-token')) {
                return Http::response([], 401);
            }

            if ($request->hasHeader('Authorization', 'Bearer renewed-token')) {
                return Http::response([
                    'type' => 'FeatureCollection',
                    'features' => [],
                ], 200);
            }

            return Http::response([], 403);
        });

        $result = Artisan::call('carbon-mapper:refresh-sources');

        // Empty source data should fail safely without writing records.
        $this->assertSame(1, $result);

        Http::assertSentCount(2);
    }

    public function test_refresh_preserves_existing_emission_when_api_returns_null(): void
    {
        CarbonMapperSourceMeasurement::create([
            'plume_id' => 'test-plume-001',
            'source_name' => 'Existing Source',
            'gas' => 'CH4',
            'emission_rate' => 125.5,
            'emission_uncertainty' => 12.5,
            'emission_unit' => 'kg/hr',
        ]);

        $auth = Mockery::mock(CarbonMapperAuthService::class);

        $auth->shouldReceive('getAccessToken')
            ->once()
            ->andReturn('test-token');

        $this->app->instance(CarbonMapperAuthService::class, $auth);

        $coverage = Mockery::mock(\App\Services\UintahBasinCoverage::class);

        $coverage->shouldReceive('bounds')
            ->once()
            ->andReturn([
                'minLon' => -110.5,
                'minLat' => 39.5,
                'maxLon' => -109.0,
                'maxLat' => 41.0,
            ]);

        $coverage->shouldReceive('contains')
            ->once()
            ->andReturn(true);

        $this->app->instance(\App\Services\UintahBasinCoverage::class, $coverage);

        Http::fake([
            'api.carbonmapper.org/*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'geometry' => [
                            'coordinates' => [-109.8, 40.2],
                        ],
                        'properties' => [
                            'gas' => 'CH4',
                            'source_name' => 'Updated Source',
                            'plume_ids' => ['test-plume-001'],
                            'emission_auto' => null,
                            'emission_uncertainty_auto' => null,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = Artisan::call('carbon-mapper:refresh-sources');

        $this->assertSame(0, $result);

        $measurement = CarbonMapperSourceMeasurement::where(
            'plume_id',
            'test-plume-001'
        )->firstOrFail();

        $this->assertSame(125.5, $measurement->emission_rate);
        $this->assertSame(12.5, $measurement->emission_uncertainty);
        $this->assertSame('kg/hr', $measurement->emission_unit);
        $this->assertSame('Updated Source', $measurement->source_name);
    }


    public function test_refresh_accepts_zero_emission_rate(): void
    {
        CarbonMapperSourceMeasurement::create([
            'plume_id' => 'test-plume-zero',
            'source_name' => 'Existing Source',
            'gas' => 'CH4',
            'emission_rate' => 125.5,
            'emission_uncertainty' => 12.5,
            'emission_unit' => 'kg/hr',
        ]);

        $auth = Mockery::mock(CarbonMapperAuthService::class);

        $auth->shouldReceive('getAccessToken')
            ->once()
            ->andReturn('test-token');

        $this->app->instance(CarbonMapperAuthService::class, $auth);

        $coverage = Mockery::mock(\App\Services\UintahBasinCoverage::class);

        $coverage->shouldReceive('bounds')
            ->once()
            ->andReturn([
                'minLon' => -110.5,
                'minLat' => 39.5,
                'maxLon' => -109.0,
                'maxLat' => 41.0,
            ]);

        $coverage->shouldReceive('contains')
            ->once()
            ->andReturn(true);

        $this->app->instance(
            \App\Services\UintahBasinCoverage::class,
            $coverage
        );

        Http::fake([
            'api.carbonmapper.org/*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'geometry' => [
                            'coordinates' => [-109.8, 40.2],
                        ],
                        'properties' => [
                            'gas' => 'CH4',
                            'source_name' => 'Updated Source',
                            'plume_ids' => ['test-plume-zero'],
                            'emission_auto' => 0,
                            'emission_uncertainty_auto' => 0,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = Artisan::call('carbon-mapper:refresh-sources');

        $this->assertSame(0, $result);

        $measurement = CarbonMapperSourceMeasurement::where(
            'plume_id',
            'test-plume-zero'
        )->firstOrFail();

        $this->assertSame(0.0, $measurement->emission_rate);
        $this->assertSame(0.0, $measurement->emission_uncertainty);
        $this->assertSame('Updated Source', $measurement->source_name);
    }

}
