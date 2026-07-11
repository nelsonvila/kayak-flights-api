<?php

declare(strict_types=1);

namespace App\Flights\Exceptions;

final class MissingScrapingConfigurationException extends FlightApiException
{
    public function __construct()
    {
        parent::__construct('Scraping provider configuration is missing.', 'MISSING_SCRAPING_CONFIGURATION', 500);
    }
}
