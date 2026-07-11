<?php

declare(strict_types=1);

namespace App\Flights\DTO;

final readonly class Carrier
{
    public function __construct(
        public ?string $code,
        public ?string $name,
    ) {}

    public function toArray(): array
    {
        return ['code' => $this->code, 'name' => $this->name];
    }
}
