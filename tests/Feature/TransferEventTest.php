<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferEventTest extends TestCase
{
    use RefreshDatabase;

    private function validEvent(array $overrides = []): array
    {
        return array_merge([
            'event_id' => 'evt-' . uniqid(),
            'station_id' => 'S1',
            'amount' => 100.50,
            'status' => 'approved',
            'created_at' => '2026-02-19T10:00:00Z',
        ], $overrides);
    }

    // ─── 1. Batch insert returns correct inserted/duplicates counts ────

    public function test_batch_insert_returns_correct_counts(): void
    {
        $events = [
            $this->validEvent(['event_id' => 'evt-1']),
            $this->validEvent(['event_id' => 'evt-2']),
            $this->validEvent(['event_id' => 'evt-3']),
        ];

        $response = $this->postJson('/api/transfers', ['events' => $events]);

        $response->assertStatus(200)
            ->assertJson([
                'inserted' => 3,
                'duplicates' => 0,
            ]);
    }

    // ─── 2. Duplicate event doesn't change totals ───────────────────────

    public function test_duplicate_event_does_not_change_totals(): void
    {
        $event = $this->validEvent(['event_id' => 'evt-dup', 'station_id' => 'S1', 'amount' => 200]);

        // First insert
        $this->postJson('/api/transfers', ['events' => [$event]]);

        // Second insert (duplicate)
        $response = $this->postJson('/api/transfers', ['events' => [$event]]);
        $response->assertStatus(200)
            ->assertJson([
                'inserted' => 0,
                'duplicates' => 1,
            ]);

        // Summary should remain the same
        $summary = $this->getJson('/api/stations/S1/summary');
        $summary->assertStatus(200)
            ->assertJson([
                'station_id' => 'S1',
                'total_approved_amount' => 200,
                'events_count' => 1,
            ]);
    }

    // ─── 3. Out-of-order arrival still produces same totals ─────────────

    public function test_out_of_order_arrival_produces_same_totals(): void
    {
        $events = [
            $this->validEvent(['event_id' => 'evt-a', 'station_id' => 'S2', 'amount' => 50, 'created_at' => '2026-02-20T10:00:00Z']),
            $this->validEvent(['event_id' => 'evt-b', 'station_id' => 'S2', 'amount' => 75, 'created_at' => '2026-02-18T10:00:00Z']),
            $this->validEvent(['event_id' => 'evt-c', 'station_id' => 'S2', 'amount' => 25, 'created_at' => '2026-02-19T10:00:00Z']),
        ];

        // Insert in reverse order
        $this->postJson('/api/transfers', ['events' => array_reverse($events)]);

        $summary = $this->getJson('/api/stations/S2/summary');
        $summary->assertStatus(200)
            ->assertJson([
                'station_id' => 'S2',
                'total_approved_amount' => 150,
                'events_count' => 3,
            ]);
    }

    // ─── 4. Concurrent ingestion of same IDs doesn't double count ───────

    public function test_concurrent_ingestion_does_not_double_count(): void
    {
        $sharedEvents = [
            $this->validEvent(['event_id' => 'evt-shared-1', 'station_id' => 'S3', 'amount' => 100]),
            $this->validEvent(['event_id' => 'evt-shared-2', 'station_id' => 'S3', 'amount' => 200]),
        ];

        // Simulate two POSTs with overlapping event_ids
        $response1 = $this->postJson('/api/transfers', ['events' => $sharedEvents]);
        $response2 = $this->postJson('/api/transfers', ['events' => $sharedEvents]);

        // First should insert both, second should find both as duplicates
        $response1->assertStatus(200);
        $response2->assertStatus(200);

        $total1 = $response1->json('inserted') + $response2->json('inserted');
        $totalDuplicates = $response1->json('duplicates') + $response2->json('duplicates');

        $this->assertEquals(2, $total1);
        $this->assertEquals(2, $totalDuplicates);

        // Verify no double-counting in summary
        $summary = $this->getJson('/api/stations/S3/summary');
        $summary->assertJson([
            'events_count' => 2,
            'total_approved_amount' => 300,
        ]);
    }

    // ─── 5. Summary endpoint correctness per station ────────────────────

    public function test_summary_endpoint_correctness_per_station(): void
    {
        $eventsS1 = [
            $this->validEvent(['event_id' => 'evt-s1-1', 'station_id' => 'S1', 'amount' => 100]),
            $this->validEvent(['event_id' => 'evt-s1-2', 'station_id' => 'S1', 'amount' => 200]),
        ];
        $eventsS2 = [
            $this->validEvent(['event_id' => 'evt-s2-1', 'station_id' => 'S2', 'amount' => 300]),
        ];

        $this->postJson('/api/transfers', ['events' => array_merge($eventsS1, $eventsS2)]);

        // Check S1
        $this->getJson('/api/stations/S1/summary')
            ->assertStatus(200)
            ->assertJson([
                'station_id' => 'S1',
                'total_approved_amount' => 300,
                'events_count' => 2,
            ]);

        // Check S2
        $this->getJson('/api/stations/S2/summary')
            ->assertStatus(200)
            ->assertJson([
                'station_id' => 'S2',
                'total_approved_amount' => 300,
                'events_count' => 1,
            ]);
    }

    // ─── 6. Validation failure returns 400 ──────────────────────────────

    public function test_validation_failure_returns_400(): void
    {
        // Missing required fields
        $response = $this->postJson('/api/transfers', ['events' => [['event_id' => 'evt-bad']]]);
        $response->assertStatus(400)
            ->assertJsonStructure(['error', 'messages']);

        // Negative amount
        $response = $this->postJson('/api/transfers', [
            'events' => [$this->validEvent(['amount' => -10])],
        ]);
        $response->assertStatus(400);

        // Invalid date
        $response = $this->postJson('/api/transfers', [
            'events' => [$this->validEvent(['created_at' => 'not-a-date'])],
        ]);
        $response->assertStatus(400);
    }

    // ─── 7. Summary only sums approved amounts ─────────────────────────

    public function test_summary_only_sums_approved_amounts(): void
    {
        $events = [
            $this->validEvent(['event_id' => 'evt-appr', 'station_id' => 'S4', 'amount' => 100, 'status' => 'approved']),
            $this->validEvent(['event_id' => 'evt-pend', 'station_id' => 'S4', 'amount' => 200, 'status' => 'pending']),
            $this->validEvent(['event_id' => 'evt-rej', 'station_id' => 'S4', 'amount' => 50, 'status' => 'rejected']),
        ];

        $this->postJson('/api/transfers', ['events' => $events]);

        $summary = $this->getJson('/api/stations/S4/summary');
        $summary->assertStatus(200)
            ->assertJson([
                'total_approved_amount' => 100,
                'events_count' => 3,
            ]);
    }

    // ─── 8. Events count includes all statuses ──────────────────────────

    public function test_events_count_includes_all_statuses(): void
    {
        $events = [
            $this->validEvent(['event_id' => 'evt-mix-1', 'station_id' => 'S5', 'status' => 'approved']),
            $this->validEvent(['event_id' => 'evt-mix-2', 'station_id' => 'S5', 'status' => 'pending']),
            $this->validEvent(['event_id' => 'evt-mix-3', 'station_id' => 'S5', 'status' => 'unknown_status']),
            $this->validEvent(['event_id' => 'evt-mix-4', 'station_id' => 'S5', 'status' => 'rejected']),
        ];

        $this->postJson('/api/transfers', ['events' => $events]);

        $this->getJson('/api/stations/S5/summary')
            ->assertJson(['events_count' => 4]);
    }

    // ─── 9. Summary returns 404 for unknown station ─────────────────────

    public function test_summary_returns_404_for_unknown_station(): void
    {
        $this->getJson('/api/stations/NONEXISTENT/summary')
            ->assertStatus(404)
            ->assertJson(['error' => 'No events found for this station.']);
    }

    // ─── 10. Empty events array returns validation error ────────────────

    public function test_empty_events_array_returns_validation_error(): void
    {
        $this->postJson('/api/transfers', ['events' => []])
            ->assertStatus(400);
    }
}
