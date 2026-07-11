<?php

declare(strict_types=1);

namespace App\Flights\Kayak;

use App\Flights\DTO\FlightSearchCriteria;

final class KayakUrlBuilder
{
    public function build(FlightSearchCriteria $criteria): string
    {
        $query = array_filter([
            'ucs' => config('flights.kayak.ucs_token') ?: null,
            'sort' => 'bestflight_a',
        ]);

        return sprintf(
            'https://www.kayak.com/flights/%s-%s/%s/%s?%s',
            rawurlencode($criteria->origin),
            rawurlencode($criteria->destination),
            rawurlencode($criteria->departureDate),
            rawurlencode($criteria->returnDate),
            http_build_query($query, '', '&', PHP_QUERY_RFC3986),
        );
    }
}
