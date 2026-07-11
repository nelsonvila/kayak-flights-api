<?php

declare(strict_types=1);

namespace App\Flights\DTO;

final readonly class FlightSearchCriteria
{
    public function __construct(
        public string $origin,
        public string $destination,
        public string $departureDate,
        public string $returnDate,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            origin: (string) $data['origin'],
            destination: (string) $data['destination'],
            departureDate: (string) $data['departure_date'],
            returnDate: (string) $data['return_date'],
        );
    }
}
