<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

final class HealthEndpointTest extends TestCase
{
    public function test_health_endpoint_returns_status(): void
    {
        Cache::put('flights:last_scrape_at', '2026-01-01T11:55:00Z', 3600);
        Redis::shouldReceive('connection->ping')->once()->andReturn('PONG');

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('services.redis', 'ok');
    }
}
