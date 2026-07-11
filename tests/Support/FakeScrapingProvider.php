<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Flights\Scraping\ScrapingProviderInterface;
use RuntimeException;

final class FakeScrapingProvider implements ScrapingProviderInterface
{
    public int $calls = 0;

    public function __construct(
        private readonly string $html,
        private readonly ?RuntimeException $exception = null,
    ) {}

    public function get(string $url): string
    {
        $this->calls++;

        if ($this->exception !== null) {
            throw $this->exception;
        }

        return $this->html;
    }
}
