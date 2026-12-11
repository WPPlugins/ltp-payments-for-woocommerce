<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/** Un evento de un tipo que este SDK todavía no conoce. Conserva el cuerpo completo. */
final readonly class UnknownEvent implements WebhookEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(private string $type, private string $eventId, private array $payload)
    {
    }
    public function type(): string
    {
        return $this->type;
    }
    public function eventId(): string
    {
        return $this->eventId;
    }
    public function payload(): array
    {
        return $this->payload;
    }
}
