<?php

declare(strict_types=1);

namespace App\Flights\Cache;

use App\Flights\DTO\FlightSearchCriteria;

final class FlightCacheKeyFactory
{
    public function freshKey(FlightSearchCriteria $criteria): string
    {
        return $this->baseKey($criteria).':fresh';
    }

    public function staleKey(FlightSearchCriteria $criteria): string
    {
        return $this->baseKey($criteria).':stale';
    }

    public function lockKey(FlightSearchCriteria $criteria): string
    {
        return $this->baseKey($criteria).':lock';
    }

    public function publicKey(FlightSearchCriteria $criteria): string
    {
        return $this->baseKey($criteria);
    }

    private function baseKey(FlightSearchCriteria $criteria): string
    {
        $prefix = (string) config('flights.cache.prefix', 'flights');

        return implode(':', [$prefix, $criteria->origin, $criteria->destination, $criteria->departureDate, $criteria->returnDate]);
    }
}
