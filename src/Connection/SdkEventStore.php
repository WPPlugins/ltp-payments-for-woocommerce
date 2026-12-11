<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\EventStore;
/** Adapta {@see ProcessedEvents} del plugin al `EventStore` del SDK. Sin lógica propia. */
final class SdkEventStore implements EventStore
{
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\ProcessedEvents $events)
    {
    }
    public function has(string $eventId): bool
    {
        return $this->events->has($eventId);
    }
    public function markProcessed(string $eventId): void
    {
        $this->events->markProcessed($eventId);
    }
}
