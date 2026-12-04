<?php

namespace Tests\Feature\CarbonMapper;

use App\Models\ExternalApiCredential;
use App\Services\CarbonMapperAuthService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CarbonMapperTokenRenewalTest extends TestCase
{
    private function token(int $expiresAt): string
    {
        $payload = rtrim(
            strtr(base64_encode(json_encode(['exp' => $expiresAt])), '+/', '-_'),
            '='
        );

        return 'test.' . $payload . '.signature';
    }

    public function test_expired_access_token_is_renewed_and_saved(): void
    {
        $oldAccess = $this->token(now()->subMinutes(5)->timestamp);
        $oldRefresh = $this->token(now()->addDays(7)->timestamp);
        $newAccess = $this->token(now()->addMinutes(30)->timestamp);
        $newRefresh = $this->token(now()->addDays(14)->timestamp);

        ExternalApiCredential::create([
            'service' => 'carbon_mapper',
            'access_token' => $oldAccess,
            'refresh_token' => $oldRefresh,
            'access_token_expires_at' => now()->subMinutes(5),
            'refresh_token_expires_at' => now()->addDays(7),
        ]);

        Http::fake([
            'api.carbonmapper.org/*' => Http::response([
                'access' => $newAccess,
                'refresh' => $newRefresh,
            ], 200),
        ]);

        $auth = new class extends CarbonMapperAuthService {
            protected function acquireRefreshLock(): void {}
            protected function releaseRefreshLock(): void {}
        };

        $this->assertSame($newAccess, $auth->getAccessToken());

        $stored = ExternalApiCredential::where(
            'service',
            'carbon_mapper'
        )->firstOrFail();

        $this->assertSame($newAccess, $stored->access_token);
        $this->assertSame($newRefresh, $stored->refresh_token);

        Http::assertSentCount(1);

        Http::assertSent(function ($request) use ($oldRefresh) {
            return $request->url() ===
                'https://api.carbonmapper.org/api/v1/token/refresh'
                && $request['refresh'] === $oldRefresh;
        });
    }

    public function test_failed_refresh_preserves_existing_credentials(): void
    {
        $oldAccess = $this->token(now()->subMinutes(5)->timestamp);
        $oldRefresh = $this->token(now()->addDays(7)->timestamp);

        ExternalApiCredential::create([
            'service' => 'carbon_mapper',
            'access_token' => $oldAccess,
            'refresh_token' => $oldRefresh,
            'access_token_expires_at' => now()->subMinutes(5),
            'refresh_token_expires_at' => now()->addDays(7),
        ]);

        Http::fake([
            'api.carbonmapper.org/*' => Http::response([
                'detail' => 'Invalid refresh token',
            ], 401),
        ]);

        $auth = new class extends CarbonMapperAuthService {
            protected function acquireRefreshLock(): void {}
            protected function releaseRefreshLock(): void {}
        };

        try {
            $auth->getAccessToken();
            $this->fail('Expected token renewal to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Carbon Mapper authentication renewal failed (HTTP 401).',
                $exception->getMessage()
            );
            $this->assertStringNotContainsString(
                $oldRefresh,
                $exception->getMessage()
            );
        }

        $stored = ExternalApiCredential::where(
            'service',
            'carbon_mapper'
        )->firstOrFail();

        $this->assertSame($oldAccess, $stored->access_token);
        $this->assertSame($oldRefresh, $stored->refresh_token);

        Http::assertSentCount(1);
    }


    public function test_reuses_token_refreshed_by_another_request(): void
    {
        $oldAccess = $this->token(now()->addMinutes(10)->timestamp);
        $newAccess = $this->token(now()->addMinutes(30)->timestamp);
        $newRefresh = $this->token(now()->addDays(14)->timestamp);

        ExternalApiCredential::create([
            'service' => 'carbon_mapper',
            'access_token' => $newAccess,
            'refresh_token' => $newRefresh,
            'access_token_expires_at' => now()->addMinutes(30),
            'refresh_token_expires_at' => now()->addDays(14),
        ]);

        Http::fake();

        $auth = new class extends CarbonMapperAuthService {
            protected function acquireRefreshLock(): void {}
            protected function releaseRefreshLock(): void {}
        };

        $this->assertSame(
            $newAccess,
            $auth->refreshAccessToken($oldAccess)
        );

        $stored = ExternalApiCredential::where(
            'service',
            'carbon_mapper'
        )->firstOrFail();

        $this->assertSame($newAccess, $stored->access_token);
        $this->assertSame($newRefresh, $stored->refresh_token);

        Http::assertNothingSent();
    }

}
