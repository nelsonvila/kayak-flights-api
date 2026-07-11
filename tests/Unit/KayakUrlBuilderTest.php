<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Flights\DTO\FlightSearchCriteria;
use App\Flights\Kayak\KayakUrlBuilder;
use Tests\TestCase;

final class KayakUrlBuilderTest extends TestCase
{
    public function test_it_builds_kayak_url(): void
    {
        config(['flights.kayak.ucs_token' => null]);

        $url = (new KayakUrlBuilder)->build(new FlightSearchCriteria('AGP', 'MAD', '2026-01-12', '2026-01-15'));

        $this->assertSame('https://www.kayak.com/flights/AGP-MAD/2026-01-12/2026-01-15?sort=bestflight_a', $url);
    }

    public function test_it_can_include_optional_ucs_token(): void
    {
        config(['flights.kayak.ucs_token' => 'n8pldp']);

        $url = (new KayakUrlBuilder)->build(new FlightSearchCriteria('AGP', 'MAD', '2026-12-12', '2026-12-15'));

        $this->assertSame('https://www.kayak.com/flights/AGP-MAD/2026-12-12/2026-12-15?ucs=n8pldp&sort=bestflight_a', $url);
    }
}
