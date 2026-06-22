# Booking Concurrency Engine

A high-concurrency seat reservation system built to solve the race condition problem in booking platforms. When 100 users simultaneously request the last available seat, exactly one succeeds and the rest receive a `409 Conflict`.

## The Problem

Distributed booking systems face a fundamental challenge: without atomic operations, two users can read `stock = 1` simultaneously, both pass the availability check, and both get confirmed — resulting in overselling.

Traditional solutions like database row locks create bottlenecks under high load. This engine uses Redis atomic operations to handle contention at the cache layer before it reaches the database.

## Architecture

Client → nginx → PHP-FPM (Laravel) → Redis (Lua atomic ops)  
↓ (async)  
MySQL (final record)

**Flow: Reserve → Pay → Confirm**

1. `POST /api/flights/{id}/reserve` — Lua script atomically checks stock, decrements it, and sets a user lock in a single `EVAL` call
2. Payment gateway processes the transaction
3. `POST /api/flights/{id}/callback` — On success, dispatches `FinalizeBookingJob` to write the confirmed booking to MySQL

## Technical Decisions

**Why Lua scripts over transactions?**
Redis `EVAL` executes atomically — no other command can run between the check and the decrement. This eliminates the TOCTOU (time-of-check/time-of-use) race condition without locks.

**Why `SETNX` for stock initialization?**
Prevents accidental overwrite if the stock key already exists in Redis (e.g. on re-deploy). Safe to call multiple times.

**Why "Reserve then Pay" and not "Pay then Reserve"?**
Charging a user before confirming seat availability creates refund complexity. The reservation hold (TTL 600s) guarantees the seat exists before payment is initiated.

**Job retry strategy**
`FinalizeBookingJob` retries 3 times with exponential backoff (10s → 30s → 60s). On permanent failure, `failed()` releases the Redis lock and returns the seat to stock — no manual intervention needed.

**HTTP response codes**
- `202 Accepted` — seat reserved, awaiting payment
- `409 Conflict / SOLD_OUT` — no seats available
- `409 Conflict / DUPLICATE_RESERVATION` — user already holds a reservation for this flight

## Stack

- PHP 8.4 / Laravel 11
- Redis 7 (atomic Lua scripts)
- MySQL 8
- Docker / nginx

## How to Run

```bash
git clone https://github.com/arbax/booking-concurrency-engine.git
cd booking-concurrency-engine

cp .env.example .env
docker-compose up -d --build

docker exec bce_app php artisan key:generate
docker exec bce_app php artisan migrate
docker exec bce_app php artisan db:seed --class=FlightSeeder

# start queue worker
docker exec bce_app php artisan queue:work
```

**Reserve a seat:**
```bash
curl -X POST http://localhost:8080/api/flights/1/reserve \
  -H "Content-Type: application/json" \
  -d '{"user_id": 101}'
```

**Run stress tests:**
```bash
docker exec bce_app php artisan test --filter=ConcurrencyStressTest
```

## Test Results
✓ user cannot double book  
✓ atomic release works correctly  
✓ double release does not inflate stock  
✓ only one succeeds out of 100 concurrent http requests

Tests: 4 passed — Duration: ~21s
