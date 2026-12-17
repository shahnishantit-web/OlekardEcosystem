<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain\Services;

use Predis\Connection\ConnectionException;
use Predis\Connection\Resource\Exception\StreamInitException;
use RedisException;
use Throwable;

/** Identifies cache transport failures that may safely fall back to durable Identity state. */
final class IdentityRedisAvailability
{
    public static function isUnavailable(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || $exception instanceof StreamInitException
            || $exception instanceof RedisException;
    }
}
