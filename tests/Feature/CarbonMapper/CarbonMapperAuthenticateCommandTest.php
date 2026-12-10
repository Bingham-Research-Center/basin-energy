<?php

namespace Tests\Feature\CarbonMapper;

use App\Models\ExternalApiCredential;
use App\Services\CarbonMapperAuthService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CarbonMapperAuthenticateCommandTest extends TestCase
{
    public function test_command_saves_encrypted_credentials(): void
    {
        $makeToken = function (string $type): string {
            $encode = fn (array $data) => rtrim(
                strtr(base64_encode(json_encode($data)), '+/', '-_'),
                '='
            );

            return $encode(['alg' => 'HS256', 'typ' => 'JWT'])
                . '.' . $encode([
                    'type' => $type,
                    'exp' => now()->addDays(7)->timestamp,
                ]) . '.test-signature';
        };

        $accessToken = $makeToken('access');
        $refreshToken = $makeToken('refresh');

        Http::fake([
            'api.carbonmapper.org/api/v1/token/pair' =>
                Http::response([
                    'access' => $accessToken,
                    'refresh' => $refreshToken,
                ], 200),
        ]);

        $this->artisan('carbon-mapper:authenticate')
            ->expectsQuestion(
                'Carbon Mapper account email',
                'test@example.com'
            )
            ->expectsQuestion(
                'Carbon Mapper account password',
                'test-password'
            )
            ->assertExitCode(0);

        $credential = ExternalApiCredential::where(
            'service',
            CarbonMapperAuthService::SERVICE
        )->firstOrFail();

        $this->assertSame(
            $accessToken,
            $credential->access_token
        );

        $this->assertSame(
            $refreshToken,
            $credential->refresh_token
        );

        $raw = DB::table('external_api_credentials')
            ->where('service', CarbonMapperAuthService::SERVICE)
            ->first();

        $this->assertStringNotContainsString(
            $accessToken,
            $raw->access_token
        );

        $this->assertStringNotContainsString(
            $refreshToken,
            $raw->refresh_token
        );

        Http::assertSentCount(1);
    }

    public function test_command_refuses_to_replace_existing_credentials(): void
    {
        ExternalApiCredential::create([
            'service' => CarbonMapperAuthService::SERVICE,
            'access_token' => 'existing-access',
            'refresh_token' => 'existing-refresh',
        ]);

        Http::fake();

        $this->artisan('carbon-mapper:authenticate')
            ->assertExitCode(1);

        $credential = ExternalApiCredential::where(
            'service',
            CarbonMapperAuthService::SERVICE
        )->firstOrFail();

        $this->assertSame(
            'existing-access',
            $credential->access_token
        );

        $this->assertSame(
            'existing-refresh',
            $credential->refresh_token
        );

        Http::assertNothingSent();
    }

    public function test_reauthentication_replaces_existing_credentials(): void
    {
        ExternalApiCredential::create([
            'service' => CarbonMapperAuthService::SERVICE,
            'access_token' => 'old-access',
            'refresh_token' => 'old-refresh',
        ]);

        $encode = fn (array $data) => rtrim(
            strtr(base64_encode(json_encode($data)), '+/', '-_'),
            '='
        );

        $header = $encode(['alg' => 'HS256', 'typ' => 'JWT']);

        $makeToken = fn (string $type) =>
            $header . '.' . $encode([
                'type' => $type,
                'exp' => now()->addDays(7)->timestamp,
            ]) . '.test-signature';

        $newAccess = $makeToken('access');
        $newRefresh = $makeToken('refresh');

        Http::fake([
            'api.carbonmapper.org/api/v1/token/pair' =>
                Http::response([
                    'access' => $newAccess,
                    'refresh' => $newRefresh,
                ], 200),
        ]);

        $this->artisan('carbon-mapper:authenticate', [
            '--reauthenticate' => true,
        ])
            ->expectsQuestion(
                'Carbon Mapper account email',
                'test@example.com'
            )
            ->expectsQuestion(
                'Carbon Mapper account password',
                'test-password'
            )
            ->assertExitCode(0);

        $credential = ExternalApiCredential::where(
            'service',
            CarbonMapperAuthService::SERVICE
        )->firstOrFail();

        $this->assertSame($newAccess, $credential->access_token);
        $this->assertSame($newRefresh, $credential->refresh_token);

        $this->assertSame(
            1,
            ExternalApiCredential::where(
                'service',
                CarbonMapperAuthService::SERVICE
            )->count()
        );

        $this->assertTrue(
            $credential->refresh_token_expires_at->isFuture()
        );

        Http::assertSentCount(1);
    }


    public function test_failed_reauthentication_preserves_existing_credentials(): void
    {
        ExternalApiCredential::create([
            'service' => CarbonMapperAuthService::SERVICE,
            'access_token' => 'existing-access',
            'refresh_token' => 'existing-refresh',
        ]);

        Http::fake([
            'api.carbonmapper.org/api/v1/token/pair' =>
                Http::response([
                    'detail' => 'Invalid credentials',
                ], 401),
        ]);

        $this->artisan('carbon-mapper:authenticate', [
            '--reauthenticate' => true,
        ])
            ->expectsQuestion(
                'Carbon Mapper account email',
                'test@example.com'
            )
            ->expectsQuestion(
                'Carbon Mapper account password',
                'incorrect-password'
            )
            ->assertExitCode(1);

        $credential = ExternalApiCredential::where(
            'service',
            CarbonMapperAuthService::SERVICE
        )->firstOrFail();

        $this->assertSame(
            'existing-access',
            $credential->access_token
        );

        $this->assertSame(
            'existing-refresh',
            $credential->refresh_token
        );

        $this->assertSame(
            1,
            ExternalApiCredential::where(
                'service',
                CarbonMapperAuthService::SERVICE
            )->count()
        );

        Http::assertSentCount(1);
    }

}
