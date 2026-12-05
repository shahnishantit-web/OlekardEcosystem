<?php

declare(strict_types=1);

namespace App\Modules\Transaction\Application\EventHandlers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Carbon\Carbon;

/** Restores the typed contracts consumed by the activity projection listeners. */
final class TransactionOutboxSubscriber
{
    public static function register(array $eventClasses): void
    {
        $contracts = [];
        foreach ($eventClasses as $class) {
            $reflection = new \ReflectionClass($class);
            $contracts[$reflection->newInstanceWithoutConstructor()->eventName()] = $reflection;
        }
        foreach (['Funding.*', 'Transfer.*', 'Withdrawal.*', 'Service.Payment.*', 'Qr.*', 'Commission.*', 'payment.*', 'refund.*'] as $pattern) {
            Event::listen($pattern, function (string $name, array $payload) use ($contracts): void {
                if (! isset($contracts[$name])) return;
                // InProcessDriver passes Event::dispatch($name, [$payload]), so wildcard
                // listeners receive one positional payload containing the decoded event.
                if (count($payload) === 1 && is_array($payload[0])) {
                    $payload = $payload[0];
                }
                $reflection = $contracts[$name];
                $arguments = [];
                foreach ($reflection->getConstructor()->getParameters() as $parameter) {
                    $key = Str::snake($parameter->getName());
                    if (! array_key_exists($key, $payload)) {
                        throw new \UnexpectedValueException("Missing {$key} in {$name} outbox payload.");
                    }
                    $value = $payload[$key];
                    $type = $parameter->getType();
                    if ($type instanceof \ReflectionNamedType && is_a($type->getName(), Carbon::class, true) && is_string($value)) {
                        $value = Carbon::parse($value);
                    }
                    $arguments[] = $value;
                }
                Event::dispatch($reflection->newInstanceArgs($arguments));
            });
        }
    }
}
