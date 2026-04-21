<?php

namespace App\Http\Controllers;

use App\Services\TransferEventService;
use Illuminate\Http\JsonResponse;

class StationController extends Controller
{
    public function __construct(
        private TransferEventService $transferEventService,
    ) {}

    /**
     * GET /api/stations/{station_id}/summary
     *
     * Return reconciliation summary for a station.
     */
    public function summary(string $station_id): JsonResponse
    {
        $summary = $this->transferEventService->getStationSummary($station_id);

        if ($summary === null) {
            return response()->json([
                'error' => 'No events found for this station.',
            ], 404);
        }

        return response()->json($summary, 200);
    }
}
