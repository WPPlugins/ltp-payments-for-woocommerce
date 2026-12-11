<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/** `receivable.created`: creación del cobro, todavía no confirma un pago. */
final readonly class ReceivableCreated implements WebhookEvent
{
    /**
     * @param array{numeric_cdp: string, lookup_code: string} $paymentCodes
     * @param array<string, mixed> $payload
     */
    public function __construct(private string $eventId, public string $merchantId, public string $receivableId, public string $status, public string $paymentCodeType, public string $currency, public string $amount, public ?string $dueDate, public string $expiresAt, public array $paymentCodes, private array $payload)
    {
    }
    /**
     * @param array<string, mixed> $payload
     * @throws \UnexpectedValueException
     */
    public static function fromPayload(string $eventId, array $payload): self
    {
        $fields = new EventPayload(WebhookEventType::ReceivableCreated->value, $payload);
        $codes = $fields->object('payment_codes');
        return new self($eventId, $fields->text('merchant_id'), $fields->text('receivable_id'), $fields->text('status'), $fields->text('payment_code_type'), $fields->text('currency'), $fields->text('amount'), $fields->optionalText('due_date'), $fields->text('expires_at'), ['numeric_cdp' => $codes->text('numeric_cdp'), 'lookup_code' => $codes->text('lookup_code')], $payload);
    }
    public function type(): string
    {
        return WebhookEventType::ReceivableCreated->value;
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
