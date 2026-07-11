<?php

declare(strict_types=1);

namespace App\Flights\Cache;

final readonly class FlightCacheEntry
{
    public function __construct(
        public array $payload,
        public string $scrapedAt,
    ) {}

    public static function fromArray(array $data): ?self
    {
        if (! isset($data['payload'], $data['scraped_at']) || ! is_array($data['payload']) || ! is_string($data['scraped_at'])) {
            return null;
        }

        return new self($data['payload'], $data['scraped_at']);
    }

    public function toArray(): array
    {
        return ['payload' => $this->payload, 'scraped_at' => $this->scrapedAt];
    }
}
