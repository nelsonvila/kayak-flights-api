<?php

declare(strict_types=1);

namespace App\Flights\Exceptions;

final class ScrapingProviderException extends FlightApiException
{
    public static function providerError(array $details = []): self
    {
        return new self('Unable to retrieve flight results.', 'SCRAPING_PROVIDER_ERROR', 502, $details);
    }

    public static function rateLimited(): self
    {
        return new self('Scraping provider rate limit reached.', 'SCRAPING_RATE_LIMITED', 429);
    }

    public static function timeout(): self
    {
        return new self('Scraping provider timed out.', 'SCRAPING_TIMEOUT', 504);
    }
}
