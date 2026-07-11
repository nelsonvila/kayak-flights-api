<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $redisStatus = 'ok';
        $httpStatus = 200;

        try {
            Redis::connection()->ping();
        } catch (Throwable) {
            $redisStatus = 'degraded';
            $httpStatus = 503;
        }

        $lastScrape = Cache::get('flights:last_scrape_at');

        return response()->json([
            'status' => $redisStatus === 'ok' ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601ZuluString(),
            'services' => [
                'redis' => $redisStatus,
            ],
            'lastScrape' => is_string($lastScrape) ? [
                'timestamp' => $lastScrape,
                'ageInSeconds' => max(0, (int) now()->diffInSeconds(Carbon::parse($lastScrape), true)),
            ] : null,
        ], $httpStatus);
    }
}
