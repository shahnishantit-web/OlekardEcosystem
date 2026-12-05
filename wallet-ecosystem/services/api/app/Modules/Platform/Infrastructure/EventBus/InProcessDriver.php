<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\EventBus;

use App\Modules\Platform\Infrastructure\Persistence\OutboxEventModel;
use Illuminate\Support\Facades\Event;

final class InProcessDriver implements EventBusDriverInterface
{
    public function dispatch(OutboxEventModel $event): void
    {
        // Wrap payload in an outer array so all listeners receive handle(array $payload)
        // via positional arg expansion — consistent with DeliverInvestigationEventsJob pattern.
        $payload = (array) $event->getAttribute('payload');
        // Keep correlation available to consumers even when a domain payload omits it.
        $correlationId = $event->getAttribute('correlation_id');
        if (! isset($payload['correlation_id']) && is_string($correlationId) && $correlationId !== '') {
            $payload['correlation_id'] = $correlationId;
        }
        Event::dispatch((string) $event->getAttribute('event_name'), [$payload]);
    }
}
