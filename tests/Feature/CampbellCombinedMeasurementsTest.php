<?php

namespace Tests\Feature;

use App\Domains\Auth\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CampbellCombinedMeasurementsTest extends TestCase
{

    public function setUp(): void
    {
        parent::setUp();

        config([
            'services.campbell_sites.horsepool.url' => 'https://horsepool.example.test/',
            'services.campbell_sites.roosevelt.url' => 'https://roosevelt.example.test/',
        ]);
    }


    private function endpoint(string $site = 'horsepool'): string
    {
        return route('frontend.user.data.realtime.logger.combined.json', [
            'site' => $site,
        ]);
    }

    public function test_combined_endpoint_returns_latest_record_and_sorted_history(): void
    {
        $this->actingAs(User::factory()->user()->create());

        Http::fake([
            '*' => Http::response(
                '<table>
                    <tr>
                        <th>TimeStamp</th>
                        <th>O3_ppb_1h</th>
                        <th>O3_ppb_8h</th>
                    </tr>
                    <tr><td>2026-12-21 12:00:00.0</td><td>42</td><td>30</td></tr>
                    <tr><td>2026-12-21 10:00:00.0</td><td>25</td><td>20</td></tr>
                    <tr><td>2026-12-21 11:00:00.0</td><td>NAN</td><td>25</td></tr>
                </table>',
                200
            ),
        ]);

        $this->getJson($this->endpoint())
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('record.TimeStamp', '2026-12-21 12:00:00.0')
            ->assertJsonPath('record.O3_ppb_1h', 42)
            ->assertJsonPath('record.O3_ppb_8h', 30)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.x', '2026-12-21 10:00:00.0')
            ->assertJsonPath('data.1.x', '2026-12-21 12:00:00.0');

        $this->getJson($this->endpoint())->assertOk();

        Http::assertSentCount(1);
    }

    public function test_unavailable_station_failure_is_cached(): void
    {
        $this->actingAs(User::factory()->user()->create());

        Http::fake([
            '*' => Http::response('Service unavailable', 503),
        ]);

        $this->getJson($this->endpoint())
            ->assertStatus(502)
            ->assertJsonPath('ok', false);

        $this->getJson($this->endpoint())
            ->assertStatus(502)
            ->assertJsonPath('message', 'Station temporarily unavailable.');

        Http::assertSentCount(1);
    }

    public function test_unsupported_response_requests_fallback(): void
    {
        $this->actingAs(User::factory()->user()->create());

        Http::fake([
            '*' => Http::response('Unsupported station response', 200),
        ]);

        $this->getJson($this->endpoint())
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('fallback', true);

        $this->getJson($this->endpoint())
            ->assertStatus(422)
            ->assertJsonPath('fallback', true);

        Http::assertSentCount(1);
    }

    public function test_guest_cannot_access_combined_measurements(): void
    {
        Http::fake();

        $this->getJson($this->endpoint())
            ->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_unknown_station_returns_not_found(): void
    {
        $this->actingAs(User::factory()->user()->create());

        Http::fake();

        $this->getJson($this->endpoint('unknown-station'))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_admin_can_access_combined_measurements(): void
    {
        $this->loginAsAdmin();

        Http::fake([
            '*' => Http::response(
                '<table>
                    <tr><th>TimeStamp</th><th>O3_ppb_1h</th></tr>
                    <tr><td>2026-12-21 12:00:00.0</td><td>42</td></tr>
                </table>',
                200
            ),
        ]);

        $this->getJson(route('admin.data.realtime.logger.combined.json', [
            'site' => 'horsepool',
        ]))
            ->assertOk()
            ->assertJsonPath('record.O3_ppb_1h', 42);

        $this->getJson($this->endpoint())->assertForbidden();

        Http::assertSentCount(1);
    }

    public function test_roosevelt_alternate_measurement_fields(): void
    {
        $this->actingAs(User::factory()->user()->create());

        Http::fake([
            '*' => Http::response(
                '<table>
                    <tr>
                        <th>TimeStamp</th>
                        <th>O3_Hr</th>
                        <th>O3_Eight_Hr</th>
                    </tr>
                    <tr><td>2026-12-21 11:00:00.0</td><td>30</td><td>20</td></tr>
                    <tr><td>2026-12-21 12:00:00.0</td><td>35</td><td>25</td></tr>
                </table>',
                200
            ),
        ]);

        $this->getJson($this->endpoint('roosevelt'))
            ->assertOk()
            ->assertJsonPath('record.O3_Hr', 35)
            ->assertJsonPath('record.O3_Eight_Hr', 25)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.y', 35);
    }
}
