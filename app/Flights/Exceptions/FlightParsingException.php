<?php

declare(strict_types=1);

namespace App\Flights\Exceptions;

final class FlightParsingException extends FlightApiException
{
    public function __construct(string $message = 'Unable to parse flight results.')
    {
        parent::__construct($message, 'FLIGHT_RESULTS_NOT_PARSEABLE', 502);
    }
}
