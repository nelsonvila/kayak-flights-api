<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Flights\Exceptions\ScrapingProviderException;
use App\Flights\Scraping\ScrapingProviderInterface;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeScrapingProvider;
use Tests\TestCase;

final class FlightsEndpointTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'cache.default' => 'array',
            'flights.airports.AGP' => 'Málaga',
            'flights.airports.MAD' => 'Madrid',
        ]);
    }

    public function test_valid_endpoint_returns_exact_json_shape_and_miss_header(): void
    {
        $provider = $this->bindProvider('kayak-embedded-json.html');

        $response = $this->getJson('/api/flights?origin=agp&destination=mad&departure_date=2026-01-12&return_date=2026-01-15');

        $response->assertOk()
            ->assertHeader('X-Cache', 'MISS')
            ->assertHeader('X-Cache-Key', 'flights:AGP:MAD:2026-01-12:2026-01-15')
            ->assertJsonStructure([
                'flights' => [[
                    'price',
                    'currency',
                    'origin' => ['code', 'city'],
                    'destination' => ['code', 'city'],
                    'departure',
                    'arrival',
                    'durationInMinutes',
                    'stopCount',
                    'flightNumber',
                    'marketingCarrier' => ['code', 'name'],
                    'operatingCarrier' => ['code', 'name'],
                ]],
            ])
            ->assertJsonPath('flights.0.price', 71)
            ->assertJsonPath('flights.0.stopCount', 0)
            ->assertJsonPath('flights.0.durationInMinutes', 75);

        $this->assertSame(1, $provider->calls);
    }

    public function test_required_parameters_and_invalid_iata_return_422(): void
    {
        $this->getJson('/api/flights')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->getJson('/api/flights?origin=AG&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15')
            ->assertStatus(422);
    }

    public function test_origin_destination_and_dates_are_validated(): void
    {
        $this->getJson('/api/flights?origin=AGP&destination=AGP&departure_date=2026-01-12&return_date=2026-01-15')
            ->assertStatus(422);

        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=not-a-date&return_date=2026-01-15')
            ->assertStatus(422);

        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-15&return_date=2026-01-15')
            ->assertStatus(422);
    }

    public function test_two_identical_requests_use_cache_once_and_hit_header(): void
    {
        $provider = $this->bindProvider('kayak-valid.html');
        $url = '/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15';

        $this->getJson($url)->assertHeader('X-Cache', 'MISS');
        $this->getJson($url)->assertHeader('X-Cache', 'HIT');

        $this->assertSame(1, $provider->calls);
    }

    public function test_different_parameters_produce_different_cache_keys(): void
    {
        $provider = $this->bindProvider('kayak-valid.html');

        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15')->assertOk();
        $this->getJson('/api/flights?origin=MAD&destination=AGP&departure_date=2026-01-12&return_date=2026-01-15')->assertOk();

        $this->assertSame(2, $provider->calls);
    }

    public function test_cache_expires_after_one_hour(): void
    {
        $provider = $this->bindProvider('kayak-valid.html');
        $url = '/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15';

        $this->travelTo('2026-01-01 12:00:00');
        $this->getJson($url)->assertHeader('X-Cache', 'MISS');
        $this->travelTo('2026-01-01 13:00:01');
        $this->getJson($url)->assertHeader('X-Cache', 'MISS');

        $this->assertSame(2, $provider->calls);
    }

    public function test_stale_cache_is_returned_when_provider_fails(): void
    {
        $url = '/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15';
        $this->bindProvider('kayak-valid.html');
        $this->getJson($url)->assertHeader('X-Cache', 'MISS');

        $this->travelTo(now()->addSeconds(3601));
        $this->app->instance(ScrapingProviderInterface::class, new FakeScrapingProvider('', ScrapingProviderException::providerError()));

        $this->getJson($url)->assertOk()->assertHeader('X-Cache', 'STALE');
    }

    public function test_provider_error_without_cache_returns_error(): void
    {
        $this->app->instance(ScrapingProviderInterface::class, new FakeScrapingProvider('', ScrapingProviderException::providerError()));

        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15')
            ->assertStatus(502)
            ->assertJsonPath('error.code', 'SCRAPING_PROVIDER_ERROR');
    }

    public function test_rate_limit_and_timeout_statuses(): void
    {
        $this->app->instance(ScrapingProviderInterface::class, new FakeScrapingProvider('', ScrapingProviderException::rateLimited()));
        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15')->assertStatus(429);

        Cache::flush();
        $this->app->instance(ScrapingProviderInterface::class, new FakeScrapingProvider('', ScrapingProviderException::timeout()));
        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15')->assertStatus(504);
    }

    public function test_blocked_or_empty_html_returns_parse_error(): void
    {
        $this->bindProvider('kayak-blocked.html');
        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15')->assertStatus(502);

        Cache::flush();
        $this->bindProvider('kayak-empty.html');
        $this->getJson('/api/flights?origin=AGP&destination=MAD&departure_date=2026-01-12&return_date=2026-01-15')->assertStatus(502);
    }

    private function bindProvider(string $fixture): FakeScrapingProvider
    {
        $provider = new FakeScrapingProvider(file_get_contents(base_path('tests/Fixtures/'.$fixture)) ?: '');
        $this->app->instance(ScrapingProviderInterface::class, $provider);

        return $provider;
    }
}
