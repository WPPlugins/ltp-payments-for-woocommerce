<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

final readonly class ReceivableCancelled implements WebhookEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(private string $eventId, public string $merchantId, public string $receivableId, public string $reason, public string $origin, private array $payload)
    {
    }
    /**
     * @param array<string, mixed> $payload
     * @throws \UnexpectedValueException
     */
    public static function fromPayload(string $eventId, array $payload): self
    {
        $fields = new EventPayload(WebhookEventType::ReceivableCancelled->value, $payload);
        return new self($eventId, $fields->text('merchant_id'), $fields->text('receivable_id'), $fields->text('reason'), $fields->text('origin'), $payload);
    }
    public function type(): string
    {
        return WebhookEventType::ReceivableCancelled->value;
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
