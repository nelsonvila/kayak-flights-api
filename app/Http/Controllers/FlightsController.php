<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Flights\DTO\FlightSearchCriteria;
use App\Flights\Services\FlightSearchService;
use App\Http\Requests\FlightSearchRequest;
use Illuminate\Http\JsonResponse;

final class FlightsController extends Controller
{
    public function __invoke(FlightSearchRequest $request, FlightSearchService $service): JsonResponse
    {
        $criteria = FlightSearchCriteria::fromArray($request->validated());
        $result = $service->search($criteria);

        return response()
            ->json($result->payload)
            ->withHeaders($result->headers);
    }
}
