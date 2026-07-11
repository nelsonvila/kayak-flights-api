<?php

declare(strict_types=1);

namespace App\Flights\Scraping;

use App\Flights\Exceptions\MissingScrapingConfigurationException;
use App\Flights\Exceptions\ScrapingProviderException;
use Composer\CaBundle\CaBundle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class ScrapingBeeProvider implements ScrapingProviderInterface
{
    public function get(string $url): string
    {
        $apiKey = (string) config('flights.scraping.scrapingbee.api_key');
        $baseUrl = (string) config('flights.scraping.scrapingbee.base_url');

        if ($apiKey === '') {
            throw new MissingScrapingConfigurationException;
        }

        $started = microtime(true);

        try {
            Log::info('scraping.started', ['provider' => 'scrapingbee']);

            $query = array_filter([
                'api_key' => $apiKey,
                'url' => $url,
                'render_js' => config('flights.scraping.render_js') ? 'true' : 'false',
                'wait' => config('flights.scraping.wait') > 0 ? (string) config('flights.scraping.wait') : null,
                'wait_browser' => config('flights.scraping.wait_browser') ?: null,
                'wait_for' => config('flights.scraping.wait_for') ?: null,
                'js_scenario' => config('flights.scraping.js_scenario') ?: null,
                'premium_proxy' => config('flights.scraping.premium_proxy') ? 'true' : null,
                'country_code' => config('flights.scraping.country_code') ?: null,
            ], static fn ($value): bool => $value !== null && $value !== '');

            $response = Http::timeout((int) config('flights.scraping.timeout'))
                ->connectTimeout((int) config('flights.scraping.connect_timeout'))
                ->withOptions(['verify' => CaBundle::getBundledCaBundlePath()])
                ->retry((int) config('flights.scraping.retry_times'), 250, throw: false)
                ->get($baseUrl, $query);
        } catch (ConnectionException) {
            Log::warning('scraping.timeout', ['provider' => 'scrapingbee']);
            throw ScrapingProviderException::timeout();
        }

        $durationMs = (int) ((microtime(true) - $started) * 1000);
        Log::info('scraping.finished', ['provider' => 'scrapingbee', 'duration_ms' => $durationMs, 'status' => $response->status()]);

        if ($response->status() === 429) {
            throw ScrapingProviderException::rateLimited();
        }

        if ($response->serverError() || $response->clientError()) {
            throw ScrapingProviderException::providerError(['provider_status' => $response->status()]);
        }

        $body = $response->body();
        if (trim($body) === '') {
            throw ScrapingProviderException::providerError(['reason' => 'empty_response']);
        }

        return $body;
    }
}
