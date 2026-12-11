<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/**
 * `payment.succeeded`: el banco confirmó el pago de un cobro. Es el aviso principal: márcalo como pagado.
 *
 * Es el ejemplo de referencia de un evento tipado: una clase por evento, `readonly`, con `fromPayload`.
 *
 * Recuerda: no se puede asumir orden (un `payment.reversed` puede llegar antes que este), y hay que comprobar que
 * `$merchantId` sea el tuyo antes de conciliar por `merchant_reference`.
 */
final readonly class PaymentSucceeded implements WebhookEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private string $eventId,
        public string $merchantId,
        public string $paymentId,
        public string $receivableId,
        /** Texto (`"350.00"`): nunca `float`. */
        public string $amount,
        public string $currency,
        /** `true`: el pago llegó durante una eliminación diferida; el pago se aplicó y la eliminación se canceló. */
        public bool $deferredDeletionCancelled,
        private array $payload
    )
    {
    }
    /**
     * @param array<string, mixed> $payload
     * @throws \UnexpectedValueException si falta un campo obligatorio o tiene otro tipo.
     */
    public static function fromPayload(string $eventId, array $payload): self
    {
        $fields = new EventPayload(WebhookEventType::PaymentSucceeded->value, $payload);
        $fields->expectText('status', 'PAID');
        return new self($eventId, $fields->text('merchant_id'), $fields->text('payment_id'), $fields->text('receivable_id'), $fields->text('amount'), $fields->text('currency'), $fields->boolean('deferred_deletion_cancelled'), $payload);
    }
    public function type(): string
    {
        return WebhookEventType::PaymentSucceeded->value;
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
