<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class FlightConcurrencyService
{
    private function stockKey(int $flightId): string
    {
        return "flight:{$flightId}:stock";
    }

    private function lockKey(int $flightId, int $userId): string
    {
        return "flight:{$flightId}:lock:{$userId}";
    }

    public function initializeStock(int $flightId, int $seats): bool
    {
        return (bool) Redis::setnx($this->stockKey($flightId), $seats);
    }

    public function attemptReservation(int $flightId, int $userId, int $ttl = 600): int
    {
        $lua = <<<'LUA'
local stock_key = KEYS[1]
local lock_key  = KEYS[2]
local ttl       = tonumber(ARGV[1])

if redis.call('EXISTS', lock_key) == 1 then
    return -1
end

local stock = tonumber(redis.call('GET', stock_key))
if not stock or stock <= 0 then
    return 0
end

redis.call('DECR', stock_key)
redis.call('SET', lock_key, 1, 'EX', ttl)

return 1
LUA;

        return (int) Redis::eval(
            $lua,
            2,
            $this->stockKey($flightId),
            $this->lockKey($flightId, $userId),
            $ttl
        );
    }

    public function releaseReservation(int $flightId, int $userId): bool
    {
        $lua = <<<'LUA'
local lock_key  = KEYS[1]
local stock_key = KEYS[2]

if redis.call('DEL', lock_key) == 1 then
    redis.call('INCR', stock_key)
    return 1
end

return 0

LUA;

        return (bool) Redis::eval(
            $lua,
            2,
            $this->lockKey($flightId, $userId),
            $this->stockKey($flightId)
        );
    }

    public function getRemainingStock(int $flightId): int
    {
        return (int) Redis::get($this->stockKey($flightId));
    }

    public function forceResetStock(int $flightId, int $seats): void
    {
        Redis::set($this->stockKey($flightId), $seats);
    }
}