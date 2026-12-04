<?php

namespace Tests\Feature\CarbonMapper;

use App\Services\CarbonMapperAuthService;
use App\Services\CarbonMapperStacService;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CarbonMapperStacAuthenticationTest extends TestCase
{
    public function test_search_uses_access_token_without_refreshing(): void
    {
        $auth = Mockery::mock(CarbonMapperAuthService::class);

        $auth->shouldReceive('getAccessToken')
            ->once()
            ->andReturn('test-access-token');

        $auth->shouldNotReceive('refreshAccessToken');

        Http::fake([
            'api.carbonmapper.org/*' => Http::response([
                'features' => [],
            ], 200),
        ]);

        $service = new CarbonMapperStacService($auth);

        $result = $service->search([
            'collections' => ['l2c-ch4'],
        ]);

        $this->assertSame(['features' => []], $result);

        Http::assertSent(function ($request) {
            return $request->url() ===
                'https://api.carbonmapper.org/api/v1/stac/search'
                && $request->hasHeader(
                    'Authorization',
                    'Bearer test-access-token'
                );
        });

        Http::assertSentCount(1);
    }

    public function test_search_refreshes_token_and_retries_after_401(): void
    {
        $auth = Mockery::mock(CarbonMapperAuthService::class);

        $auth->shouldReceive('getAccessToken')
            ->once()
            ->andReturn('expired-access-token');

        $auth->shouldReceive('refreshAccessToken')
            ->once()
            ->with('expired-access-token')
            ->andReturn('renewed-access-token');

        Http::fake(function ($request) {
            if ($request->hasHeader(
                'Authorization',
                'Bearer expired-access-token'
            )) {
                return Http::response(['detail' => 'Unauthorized'], 401);
            }

            return Http::response(['features' => []], 200);
        });

        $service = new CarbonMapperStacService($auth);

        $result = $service->search([
            'collections' => ['l2c-ch4'],
        ]);

        $this->assertSame(['features' => []], $result);

        Http::assertSentCount(2);

        Http::assertSent(function ($request) {
            return $request->hasHeader(
                'Authorization',
                'Bearer renewed-access-token'
            );
        });
    }


    public function test_search_stops_after_second_401(): void
    {
        $auth = Mockery::mock(CarbonMapperAuthService::class);

        $auth->shouldReceive('getAccessToken')
            ->once()
            ->andReturn('expired-access-token');

        $auth->shouldReceive('refreshAccessToken')
            ->once()
            ->with('expired-access-token')
            ->andReturn('renewed-access-token');

        Http::fake([
            'api.carbonmapper.org/*' => Http::response(
                ['detail' => 'Unauthorized'],
                401
            ),
        ]);

        $service = new CarbonMapperStacService($auth);

        try {
            $service->search([
                'collections' => ['l2c-ch4'],
            ]);

            $this->fail('Expected the STAC request to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Carbon Mapper STAC error (HTTP 401).',
                $exception->getMessage()
            );
        }

        Http::assertSentCount(2);
    }

}
