<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReservationsRequest;
use App\Services\MewsReservationService;

class ReservationsController extends Controller
{
    public function __construct(
        protected MewsReservationService $reservationService
    ) {}

    /**
     * GET /api/mews/reservations
     *
     * Retrieve hotel reservations from Mews filtered by dates and status.
     */
    public function __invoke(ReservationsRequest $request)
    {
        $result = $this->reservationService->getReservations(
            $request->validated('property_id'),
            $request->validated('check_in'),
            $request->validated('check_out'),
            $request->validated('status')
        );

        return response()->json($result);
    }
}
