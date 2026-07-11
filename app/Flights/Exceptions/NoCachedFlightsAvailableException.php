<?php

declare(strict_types=1);

namespace App\Flights\Exceptions;

final class NoCachedFlightsAvailableException extends FlightApiException
{
    public function __construct()
    {
        parent::__construct('Flight results are temporarily unavailable.', 'FLIGHTS_UNAVAILABLE', 503);
    }
}
