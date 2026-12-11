<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/** El evento `webhook.test` enviado desde el Portal Comercio. */
final readonly class WebhookTest implements WebhookEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(private string $eventId, public string $merchantId, public string $endpointId, public bool $test, public string $message, private array $payload)
    {
    }
    /**
     * @param array<string, mixed> $payload
     * @throws \UnexpectedValueException
     */
    public static function fromPayload(string $eventId, array $payload): self
    {
        $fields = new EventPayload(WebhookEventType::WebhookTest->value, $payload);
        return new self($eventId, $fields->text('merchant_id'), $fields->text('endpoint_id'), $fields->boolean('test'), $fields->text('message'), $payload);
    }
    public function type(): string
    {
        return WebhookEventType::WebhookTest->value;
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
