<?php

declare(strict_types=1);

namespace App\Flights\DTO;

final readonly class Airport
{
    public function __construct(
        public string $code,
        public ?string $city,
    ) {}

    public function toArray(): array
    {
        return ['code' => $this->code, 'city' => $this->city];
    }
}
