<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Flights\Exceptions\MissingScrapingConfigurationException;
use App\Flights\Exceptions\ScrapingProviderException;
use App\Flights\Scraping\ScrapingBeeProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ScrapingBeeProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'flights.scraping.scrapingbee.api_key' => 'test-key',
            'flights.scraping.scrapingbee.base_url' => 'https://app.scrapingbee.com/api/v1/',
            'flights.scraping.retry_times' => 0,
            'flights.scraping.render_js' => true,
            'flights.scraping.wait' => 0,
            'flights.scraping.wait_browser' => null,
            'flights.scraping.wait_for' => null,
            'flights.scraping.js_scenario' => null,
            'flights.scraping.premium_proxy' => false,
            'flights.scraping.country_code' => null,
        ]);
    }

    public function test_successful_response_returns_html(): void
    {
        Http::fake(['app.scrapingbee.com/*' => Http::response('<html></html>', 200)]);

        $this->assertSame('<html></html>', (new ScrapingBeeProvider)->get('https://www.kayak.com/flights/AGP-MAD/2026-01-12/2026-01-15?sort=bestflight_a'));
    }

    public function test_optional_scrapingbee_options_are_sent_when_configured(): void
    {
        config([
            'flights.scraping.wait' => 5000,
            'flights.scraping.wait_browser' => 'networkidle2',
            'flights.scraping.wait_for' => '#flight-results-list-wrapper',
            'flights.scraping.js_scenario' => '{"instructions":[{"wait":1000}]}',
            'flights.scraping.premium_proxy' => true,
            'flights.scraping.country_code' => 'us',
        ]);

        Http::fake(['app.scrapingbee.com/*' => Http::response('<html></html>', 200)]);

        (new ScrapingBeeProvider)->get('https://example.test');

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://app.scrapingbee.com/api/v1/?api_key=test-key&url=https%3A%2F%2Fexample.test&render_js=true&wait=5000&wait_browser=networkidle2&wait_for=%23flight-results-list-wrapper&js_scenario=%7B%22instructions%22%3A%5B%7B%22wait%22%3A1000%7D%5D%7D&premium_proxy=true&country_code=us';
        });
    }

    public function test_missing_api_key_fails_fast(): void
    {
        config(['flights.scraping.scrapingbee.api_key' => '']);

        $this->expectException(MissingScrapingConfigurationException::class);
        (new ScrapingBeeProvider)->get('https://example.test');
    }

    public function test_4xx_and_5xx_are_provider_errors(): void
    {
        Http::fake(['app.scrapingbee.com/*' => Http::response('bad request', 400)]);

        $this->expectException(ScrapingProviderException::class);
        (new ScrapingBeeProvider)->get('https://example.test');
    }

    public function test_rate_limit_maps_to_429(): void
    {
        Http::fake(['app.scrapingbee.com/*' => Http::response('limited', 429)]);

        try {
            (new ScrapingBeeProvider)->get('https://example.test');
            $this->fail('Expected exception.');
        } catch (ScrapingProviderException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }
    }

    public function test_timeout_maps_to_504(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        try {
            (new ScrapingBeeProvider)->get('https://example.test');
            $this->fail('Expected exception.');
        } catch (ScrapingProviderException $exception) {
            $this->assertSame(504, $exception->statusCode());
        }
    }
}
