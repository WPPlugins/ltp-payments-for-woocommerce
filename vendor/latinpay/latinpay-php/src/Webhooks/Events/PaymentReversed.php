<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/** `payment.reversed`: no se puede asumir que llegue después de `payment.succeeded`. */
final readonly class PaymentReversed implements WebhookEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(private string $eventId, public string $merchantId, public string $paymentId, public string $receivableId, public string $amount, public string $currency, public string $status, private array $payload)
    {
    }
    /**
     * @param array<string, mixed> $payload
     * @throws \UnexpectedValueException
     */
    public static function fromPayload(string $eventId, array $payload): self
    {
        $fields = new EventPayload(WebhookEventType::PaymentReversed->value, $payload);
        $fields->expectText('status', 'REVERSED');
        return new self($eventId, $fields->text('merchant_id'), $fields->text('payment_id'), $fields->text('receivable_id'), $fields->text('amount'), $fields->text('currency'), $fields->text('status'), $payload);
    }
    public function type(): string
    {
        return WebhookEventType::PaymentReversed->value;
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
