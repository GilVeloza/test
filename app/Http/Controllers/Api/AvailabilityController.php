<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Services\MewsAvailabilityService;

class AvailabilityController extends Controller
{
    public function __construct(
        protected MewsAvailabilityService $availabilityService
    ) {}

    /**
     * GET /api/mews/availability
     *
     * Retrieve hotel room availability and pricing from Mews.
     */
    public function __invoke(AvailabilityRequest $request)
    {
        $result = $this->availabilityService->getAvailability(
            $request->validated('property_id'),
            $request->validated('check_in'),
            $request->validated('check_out'),
            (int) $request->validated('adults')
        );

        return response()->json($result);
    }
}
