<?php

declare(strict_types=1);

namespace App\Flights\DTO;

final readonly class FlightSearchResult
{
    public function __construct(
        public array $payload,
        public array $headers,
    ) {}
}
