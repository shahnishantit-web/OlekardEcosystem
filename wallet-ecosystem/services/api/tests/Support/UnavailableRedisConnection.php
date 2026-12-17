<?php

declare(strict_types=1);

namespace Tests\Support;

use Predis\Connection\Resource\Exception\StreamInitException;

final class UnavailableRedisConnection extends FakeRedisConnection
{
    public function get(string $key): mixed
    {
        throw new StreamInitException('Redis unavailable for test.');
    }

    public function exists(string ...$keys): int
    {
        throw new StreamInitException('Redis unavailable for test.');
    }

    public function setex(string $key, int $seconds, mixed $value): string
    {
        throw new StreamInitException('Redis unavailable for test.');
    }

    public function del(string ...$keys): int
    {
        throw new StreamInitException('Redis unavailable for test.');
    }
}
