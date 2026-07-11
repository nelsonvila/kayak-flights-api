<?php

declare(strict_types=1);

namespace App\Flights\DTO;

final readonly class Flight
{
    public function __construct(
        public ?int $price,
        public ?string $currency,
        public Airport $origin,
        public Airport $destination,
        public ?string $departure,
        public ?string $arrival,
        public ?int $durationInMinutes,
        public ?int $stopCount,
        public ?string $flightNumber,
        public Carrier $marketingCarrier,
        public Carrier $operatingCarrier,
    ) {}

    public function toArray(): array
    {
        return [
            'price' => $this->price,
            'currency' => $this->currency,
            'origin' => $this->origin->toArray(),
            'destination' => $this->destination->toArray(),
            'departure' => $this->departure,
            'arrival' => $this->arrival,
            'durationInMinutes' => $this->durationInMinutes,
            'stopCount' => $this->stopCount,
            'flightNumber' => $this->flightNumber,
            'marketingCarrier' => $this->marketingCarrier->toArray(),
            'operatingCarrier' => $this->operatingCarrier->toArray(),
        ];
    }
}
