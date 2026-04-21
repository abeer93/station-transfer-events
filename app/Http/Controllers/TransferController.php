<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransferEventsRequest;
use App\Services\TransferEventService;
use Illuminate\Http\JsonResponse;

class TransferController extends Controller
{
    public function __construct(
        private TransferEventService $transferEventService,
    ) {}

    /**
     * POST /api/transfers
     *
     * Ingest a batch of transfer events idempotently.
     */
    public function store(StoreTransferEventsRequest $request): JsonResponse
    {
        $result = $this->transferEventService->ingestEvents(
            $request->validated()['events']
        );

        return response()->json($result, 200);
    }
}
