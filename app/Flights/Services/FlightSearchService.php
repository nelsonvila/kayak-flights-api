<?php

declare(strict_types=1);

namespace App\Flights\Services;

use App\Flights\Cache\FlightCacheEntry;
use App\Flights\Cache\FlightCacheRepository;
use App\Flights\DTO\FlightSearchCriteria;
use App\Flights\DTO\FlightSearchResult;
use App\Flights\Exceptions\NoCachedFlightsAvailableException;
use App\Flights\Kayak\KayakFlightParser;
use App\Flights\Kayak\KayakUrlBuilder;
use App\Flights\Scraping\ScrapingProviderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

final class FlightSearchService
{
    public function __construct(
        private readonly FlightCacheRepository $cache,
        private readonly KayakUrlBuilder $urlBuilder,
        private readonly KayakFlightParser $parser,
        private readonly ScrapingProviderInterface $provider,
    ) {}

    public function search(FlightSearchCriteria $criteria): FlightSearchResult
    {
        $fresh = $this->cache->fresh($criteria);
        if ($fresh !== null) {
            Log::info('flights.cache_hit', ['cache_key' => $this->cache->publicKey($criteria)]);

            return $this->result($criteria, $fresh, 'HIT');
        }

        Log::info('flights.cache_miss', ['cache_key' => $this->cache->publicKey($criteria)]);
        $lock = $this->cache->lock($criteria);

        try {
            return $lock->block((int) config('flights.cache.lock_wait_seconds'), function () use ($criteria): FlightSearchResult {
                $freshAfterWait = $this->cache->fresh($criteria);
                if ($freshAfterWait !== null) {
                    return $this->result($criteria, $freshAfterWait, 'HIT');
                }

                return $this->scrapeAndCache($criteria);
            });
        } catch (Throwable $exception) {
            $stale = $this->cache->stale($criteria);
            if ($stale !== null) {
                Log::warning('flights.cache_stale', ['cache_key' => $this->cache->publicKey($criteria), 'reason' => $exception::class]);

                return $this->result($criteria, $stale, 'STALE');
            }

            if ($exception instanceof NoCachedFlightsAvailableException) {
                throw $exception;
            }

            throw $exception;
        } finally {
            optional($lock)->release();
        }
    }

    private function scrapeAndCache(FlightSearchCriteria $criteria): FlightSearchResult
    {
        $url = $this->urlBuilder->build($criteria);
        $html = $this->provider->get($url);
        $flights = $this->parser->parse($html, $criteria);
        $payload = ['flights' => array_map(fn ($flight) => $flight->toArray(), $flights)];
        $scrapedAt = now()->toIso8601ZuluString();
        $entry = $this->cache->put($criteria, $payload, $scrapedAt);

        Log::info('flights.scraped', ['cache_key' => $this->cache->publicKey($criteria), 'flight_count' => count($flights)]);

        return $this->result($criteria, $entry, 'MISS');
    }

    private function result(FlightSearchCriteria $criteria, FlightCacheEntry $entry, string $cache): FlightSearchResult
    {
        return new FlightSearchResult($entry->payload, [
            'X-Cache' => $cache,
            'X-Cache-Key' => $this->cache->publicKey($criteria),
            'X-Scraped-At' => $entry->scrapedAt,
            'Age' => (string) $this->ageInSeconds($entry->scrapedAt),
        ]);
    }

    private function ageInSeconds(string $scrapedAt): int
    {
        return max(0, (int) now()->diffInSeconds(Carbon::parse($scrapedAt), true));
    }
}
