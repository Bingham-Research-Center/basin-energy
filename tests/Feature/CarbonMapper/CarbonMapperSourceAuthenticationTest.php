<?php

namespace Tests\Feature\CarbonMapper;

use App\Services\CarbonMapperAuthService;
use App\Services\CarbonMapperSourceService;
use App\Services\UintahBasinCoverage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CarbonMapperSourceAuthenticationTest extends TestCase
{
    public function test_source_request_retries_once_after_401(): void
    {
        Cache::forget('carbon_mapper.uintah_basin.source_emissions.v1');

        $auth = Mockery::mock(CarbonMapperAuthService::class);
        $auth->shouldReceive('getAccessToken')
            ->once()
            ->andReturn('expired-token');

        $auth->shouldReceive('refreshAccessToken')
            ->once()
            ->with('expired-token')
            ->andReturn('renewed-token');

        Http::fake(function ($request) {
            if ($request->hasHeader('Authorization', 'Bearer expired-token')) {
                return Http::response([], 401);
            }

            if ($request->hasHeader('Authorization', 'Bearer renewed-token')) {
                return Http::response(['features' => []], 200);
            }

            return Http::response([], 403);
        });

        $service = new CarbonMapperSourceService($auth);
        $coverage = app(UintahBasinCoverage::class);

        $this->assertSame([], $service->byPlumeId($coverage));

        Http::assertSentCount(2);
    }
}
