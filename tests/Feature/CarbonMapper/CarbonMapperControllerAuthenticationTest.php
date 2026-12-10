<?php

namespace Tests\Feature\CarbonMapper;

use App\Http\Controllers\Frontend\CarbonMapperController;
use App\Services\CarbonMapperAuthService;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CarbonMapperControllerAuthenticationTest extends TestCase
{
    public function test_controller_retries_once_after_401(): void
    {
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
                return Http::response([
                    'type' => 'FeatureCollection',
                    'features' => [],
                ], 200);
            }

            return Http::response([], 403);
        });

        $controller = new class($auth) extends CarbonMapperController {
            public function testAuthenticatedGet(string $url)
            {
                return $this->carbonMapperGet($url);
            }
        };

        $response = $controller->testAuthenticatedGet(
            'https://api.carbonmapper.org/api/v1/catalog/asset/test'
        );

        $this->assertSame(200, $response->status());
        $this->assertSame('FeatureCollection', $response->json('type'));

        Http::assertSentCount(2);
    }
}
