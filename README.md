# Station Transfer Events API

A Laravel application that ingests station transfer events safely (idempotent + concurrency-safe) and exposes a reconciliation summary per station.

## Tech Stack & Requirements

- **PHP** 8.2+
- **Laravel** 11.x
- **MySQL** 8.0
- **Docker** & **Docker Compose** (optional, for containerized setup)
- **Composer** 2.x

---

## How to Run Locally

```bash
# 1. Install dependencies
composer install

# 2. Copy and configure environment
cp .env.example .env
php artisan key:generate

# 3. Configure MySQL in .env
#    DB_CONNECTION=mysql
#    DB_HOST=127.0.0.1
#    DB_PORT=3306
#    DB_DATABASE=station_transfer_events
#    DB_USERNAME=root
#    DB_PASSWORD=

# 4. Create the database
mysql -u root -e "CREATE DATABASE IF NOT EXISTS station_transfer_events;"

# 5. Run migrations
php artisan migrate

# 6. Start the server
php artisan serve
# Or use: make run
```

The API is now available at `http://localhost:8000/api`.

---

## How to Run with Docker

```bash
# Build and start (app + MySQL)
docker compose up --build

# Or use: make docker-up
```

The app will automatically run migrations on startup and be available at `http://localhost:8000/api`.  
The MySQL service is exposed on port `3307` (host) → `3306` (container).

To stop:

```bash
docker compose down
# Or use: make docker-down
```

---

## How to Run Tests

Tests use **SQLite in-memory** (configured in `phpunit.xml`), so no MySQL setup is needed to run them.

```bash
# Local
php artisan test
# Or use: make test

# Docker
docker compose run --rm app php artisan test
# Or use: make docker-test
```

---

## API Examples (curl)

### POST /api/transfers — Ingest Events

```bash
curl -X POST http://localhost:8000/api/transfers \
  -H "Content-Type: application/json" \
  -d '{
    "events": [
      {
        "event_id": "evt-001",
        "station_id": "S1",
        "amount": 100.50,
        "status": "approved",
        "created_at": "2026-02-19T10:00:00Z"
      },
      {
        "event_id": "evt-002",
        "station_id": "S1",
        "amount": 200.00,
        "status": "pending",
        "created_at": "2026-02-19T11:00:00Z"
      }
    ]
  }'
```

**Response (200):**

```json
{
  "inserted": 2,
  "duplicates": 0
}
```

### GET /api/stations/{station_id}/summary — Station Summary

```bash
curl http://localhost:8000/api/stations/S1/summary
```

**Response (200):**

```json
{
  "station_id": "S1",
  "total_approved_amount": 100.50,
  "events_count": 2
}
```

---

## Design Notes

### Idempotency Strategy

- The `event_id` column has a **unique database constraint**.
- Ingestion uses Laravel's `insertOrIgnore()` which translates to `INSERT IGNORE` in MySQL.
- The implementation avoids a “check-then-insert” pattern, which is unsafe under concurrency, and instead relies on the database to enforce uniqueness atomically.
- If a duplicate `event_id` is encountered, it is silently skipped — never overwritten.
- The response reports the exact count of newly inserted rows vs. duplicates.

### Concurrency Strategy

- **Database-level enforcement**: The unique constraint on `event_id` ensures that two concurrent POST requests with overlapping `event_id` values will never result in double-inserts.
- This is simpler and more reliable than application-level locking (no distributed lock needed, no race windows).
- `insertOrIgnore()` handles the conflict atomically within the database transaction.

### Error Handling Strategy: Fail-Fast

- **Whole-batch rejection**: If any event in the batch fails validation, the entire request is rejected with a `400` status.
- This is the simplest and safest approach — the client can fix and resubmit the entire batch.
- Since ingestion is idempotent, resubmitting previously-sent events has no side effects.

### `events_count` Decision

- `events_count` counts **all stored events** for the station, regardless of status.
- `total_approved_amount` only sums events with `status == "approved"`.

### Tradeoffs

| Decision | Pro | Con |
|----------|-----|-----|
| `insertOrIgnore` | Simple, atomic, no locks | Cannot return *which* specific events were duplicates |
| Fail-fast validation | Simple client contract | Client must fix all errors before any events are accepted |
| DB unique constraint | Rock-solid concurrency safety | Slight overhead on every insert (index check) |

---

## Project Structure

```
app/
├── Http/
│   ├── Controllers/
│   │   ├── TransferController.php     # POST /api/transfers
│   │   └── StationController.php      # GET /api/stations/{id}/summary
│   └── Requests/
│       └── StoreTransferEventsRequest.php  # Input validation
├── Models/
│   └── TransferEvent.php              # Eloquent model
└── Services/
    └── TransferEventService.php       # Business logic

database/migrations/
└── 2026_04_02_220000_create_transfer_events_table.php

routes/
└── api.php                            # API route definitions

tests/Feature/
└── TransferEventTest.php              # 10 feature tests
```

---

## OpenAPI Specification

See [`openapi.yaml`](openapi.yaml) for the full API specification.
