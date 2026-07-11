<?php

declare(strict_types=1);

namespace App\Flights\Cache;

use App\Flights\DTO\FlightSearchCriteria;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

final class FlightCacheRepository
{
    public function __construct(private readonly FlightCacheKeyFactory $keys) {}

    public function fresh(FlightSearchCriteria $criteria): ?FlightCacheEntry
    {
        $data = Cache::get($this->keys->freshKey($criteria));

        return is_array($data) ? FlightCacheEntry::fromArray($data) : null;
    }

    public function stale(FlightSearchCriteria $criteria): ?FlightCacheEntry
    {
        $data = Cache::get($this->keys->staleKey($criteria));

        return is_array($data) ? FlightCacheEntry::fromArray($data) : null;
    }

    public function put(FlightSearchCriteria $criteria, array $payload, string $scrapedAt): FlightCacheEntry
    {
        $entry = new FlightCacheEntry($payload, $scrapedAt);
        Cache::put($this->keys->freshKey($criteria), $entry->toArray(), (int) config('flights.cache.ttl'));
        Cache::put($this->keys->staleKey($criteria), $entry->toArray(), (int) config('flights.cache.stale_ttl'));
        Cache::put('flights:last_scrape_at', $scrapedAt, (int) config('flights.cache.stale_ttl'));

        return $entry;
    }

    public function lock(FlightSearchCriteria $criteria): Lock
    {
        return Cache::lock($this->keys->lockKey($criteria), (int) config('flights.cache.lock_seconds'));
    }

    public function publicKey(FlightSearchCriteria $criteria): string
    {
        return $this->keys->publicKey($criteria);
    }
}
