<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TransferEventService
{
    /**
     * Ingest a batch of transfer events.
     *
     * Uses insertOrIgnore with DB unique constraint on event_id
     * to guarantee idempotency and concurrency safety.
     *
     * @param  array  $events
     * @return array{inserted: int, duplicates: int}
     */
    public function ingestEvents(array $events): array
    {
        $inserted = 0;
        $duplicates = 0;
        $now = now();

        // Process events in chunks to handle large batches efficiently
        $chunks = array_chunk($events, 100);

        foreach ($chunks as $chunk) {
            $records = array_map(function (array $event) use ($now) {
                return [
                    'event_id' => $event['event_id'],
                    'station_id' => $event['station_id'],
                    'amount' => $event['amount'],
                    'status' => $event['status'],
                    'event_created_at' => $event['created_at'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }, $chunk);

            // insertOrIgnore silently skips rows that violate the unique constraint.
            // Returns the number of rows actually inserted.
            $chunkInserted = DB::table('transfer_events')->insertOrIgnore($records);

            $inserted += $chunkInserted;
            $duplicates += count($chunk) - $chunkInserted;
        }

        Log::info('Transfer events ingested', [
            'inserted' => $inserted,
            'duplicates' => $duplicates,
            'total' => count($events),
        ]);

        return [
            'inserted' => $inserted,
            'duplicates' => $duplicates,
        ];
    }

    /**
     * Get the reconciliation summary for a given station.
     *
     * @param  string  $stationId
     * @return array|null  null if station has no events
     */
    public function getStationSummary(string $stationId): ?array
    {
        $result = DB::table('transfer_events')
            ->where('station_id', $stationId)
            ->selectRaw('COUNT(*) as events_count')
            ->selectRaw("SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END) as total_approved_amount")
            ->first();

        if ($result === null || (int) $result->events_count === 0) {
            return null;
        }

        return [
            'station_id' => $stationId,
            'total_approved_amount' => (float) $result->total_approved_amount,
            'events_count' => (int) $result->events_count,
        ];

            // 'total_approved_amount' => round((float) $result->total_approved_amount, 2),
    }
}
