<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\Cache;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class IdempotencyCacheRepository
{
    private const KEY_PREFIX = 'idempotency:';

    public function find(string $actorId, string $key): ?array
    {
        try {
            $value = Cache::store('idempotency')->get($this->buildKey($actorId, $key));
        } catch (\Throwable $exception) {
            // Redis is an acceleration layer only; callers fall back to the durable DB record.
            Log::warning('idempotency.cache_unavailable', ['operation' => 'read', 'error' => $exception->getMessage()]);
            return null;
        }

        return $value !== null ? json_decode($value, true) : null;
    }

    public function store(string $actorId, string $key, array $response, int $ttl): void
    {
        try {
            Cache::store('idempotency')->put(
                $this->buildKey($actorId, $key),
                json_encode($response),
                $ttl,
            );
        } catch (\Throwable $exception) {
            // The authoritative idempotency response was written to PostgreSQL first.
            Log::warning('idempotency.cache_unavailable', ['operation' => 'write', 'error' => $exception->getMessage()]);
        }
    }

    public function delete(string $actorId, string $key): void
    {
        try {
            Cache::store('idempotency')->forget($this->buildKey($actorId, $key));
        } catch (\Throwable $exception) {
            Log::warning('idempotency.cache_unavailable', ['operation' => 'delete', 'error' => $exception->getMessage()]);
        }
    }

    private function buildKey(string $actorId, string $key): string
    {
        return self::KEY_PREFIX.$actorId.':'.$key;
    }
}
