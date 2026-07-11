<?php

declare(strict_types=1);

namespace App\Flights\Scraping;

interface ScrapingProviderInterface
{
    public function get(string $url): string;
}
