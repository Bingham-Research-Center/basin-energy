<?php

namespace Tests\Feature\CarbonMapper;

use App\Models\ExternalApiCredential;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CarbonMapperCredentialStorageTest extends TestCase
{
    public function test_tokens_are_encrypted_and_hidden(): void
    {
        $credentials = ExternalApiCredential::create([
            'service' => 'carbon_mapper',
            'access_token' => 'test-access-secret',
            'refresh_token' => 'test-refresh-secret',
            'access_token_expires_at' => now()->addMinutes(30),
            'refresh_token_expires_at' => now()->addDays(7),
        ]);

        $stored = DB::table('external_api_credentials')
            ->where('service', 'carbon_mapper')
            ->first();

        $this->assertNotSame(
            'test-access-secret',
            $stored->access_token
        );

        $this->assertNotSame(
            'test-refresh-secret',
            $stored->refresh_token
        );

        $this->assertSame(
            'test-access-secret',
            $credentials->fresh()->access_token
        );

        $this->assertSame(
            'test-refresh-secret',
            $credentials->fresh()->refresh_token
        );

        $serialized = $credentials->toArray();

        $this->assertArrayNotHasKey('access_token', $serialized);
        $this->assertArrayNotHasKey('refresh_token', $serialized);
    }
}
