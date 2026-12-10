<?php

namespace Tests\Feature\CarbonMapper;

use App\Models\ExternalApiCredential;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CarbonMapperCredentialAlertTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();

        config([
            'services.carbon_mapper.alert_email' => 'admin@example.com',
        ]);
    }

    private function createCredentials($expiresAt): void
    {
        ExternalApiCredential::create([
            'service' => 'carbon_mapper',
            'access_token' => 'test-access-token',
            'refresh_token' => 'test-refresh-token',
            'access_token_expires_at' => now()->addMinutes(30),
            'refresh_token_expires_at' => $expiresAt,
        ]);
    }

    public function test_no_alert_when_token_has_more_than_24_hours_remaining(): void
    {
        $this->createCredentials(now()->addHours(48));

        $this->artisan('carbon-mapper:check-credentials')
            ->assertExitCode(0);

        Mail::assertNothingOutgoing();
    }

    public function test_alert_when_token_expires_within_24_hours(): void
    {
        $this->createCredentials(now()->addHours(12));

        $this->artisan('carbon-mapper:check-credentials')
            ->assertExitCode(0);

        Mail::assertSentCount(1);
    }

    public function test_alert_when_token_has_expired(): void
    {
        $this->createCredentials(now()->subHour());

        $this->artisan('carbon-mapper:check-credentials')
            ->assertExitCode(0);

        Mail::assertSentCount(1);
    }

    public function test_duplicate_alerts_are_prevented(): void
    {
        $this->createCredentials(now()->addHours(12));

        $this->artisan('carbon-mapper:check-credentials')
            ->assertExitCode(0);

        $this->artisan('carbon-mapper:check-credentials')
            ->assertExitCode(0);

        Mail::assertSentCount(1);
    }

    public function test_missing_credentials_do_not_send_email(): void
    {
        $this->artisan('carbon-mapper:check-credentials')
            ->assertExitCode(0);

        Mail::assertNothingOutgoing();
    }
public function test_email_failure_does_not_crash_command(): void
{
    $this->createCredentials(now()->addHours(12));

    Mail::shouldReceive('to')
        ->once()
        ->with('admin@example.com')
        ->andReturnUsing(function () {
            throw new \RuntimeException('Simulated email failure');
        });

$this->artisan('carbon-mapper:check-credentials')
    ->assertExitCode(1);
}
}
