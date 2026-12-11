<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/** Selecciona el evento después de verificar la autenticidad del aviso. */
final class WebhookEventFactory
{
    /**
     * @param array<string, mixed> $payload
     * @throws \UnexpectedValueException si el tipo es conocido pero su payload es inválido.
     */
    public static function create(string $type, string $eventId, array $payload): WebhookEvent
    {
        return match ($type) {
            WebhookEventType::PaymentSucceeded->value => PaymentSucceeded::fromPayload($eventId, $payload),
            WebhookEventType::PaymentReversed->value => PaymentReversed::fromPayload($eventId, $payload),
            WebhookEventType::ReceivableCreated->value => ReceivableCreated::fromPayload($eventId, $payload),
            WebhookEventType::ReceivableExpired->value => ReceivableExpired::fromPayload($eventId, $payload),
            WebhookEventType::ReceivableDeletionScheduled->value => ReceivableDeletionScheduled::fromPayload($eventId, $payload),
            WebhookEventType::ReceivableDeleted->value => ReceivableDeleted::fromPayload($eventId, $payload),
            WebhookEventType::ReceivableCancelled->value => ReceivableCancelled::fromPayload($eventId, $payload),
            WebhookEventType::ReceivableReactivated->value => ReceivableReactivated::fromPayload($eventId, $payload),
            WebhookEventType::WebhookTest->value => WebhookTest::fromPayload($eventId, $payload),
            default => new UnknownEvent($type, $eventId, $payload),
        };
    }
}
