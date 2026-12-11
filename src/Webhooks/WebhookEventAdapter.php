<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Connection\EventKind;
use LTPPayments\WooCommerce\Connection\IncomingEvent;
use LTPPayments\WooCommerce\Orders\PaymentFact;
/**
 * Convierte un {@see IncomingEvent} verificado en un {@see PaymentFact} del dominio de pedidos (diseño §13.1).
 * Punto de extensión para cuando Core y el SDK entreguen los campos nuevos de «Solo cobros».
 */
final class WebhookEventAdapter
{
    public static function toPaymentFact(IncomingEvent $event): ?PaymentFact
    {
        return match ($event->kind) {
            EventKind::PaymentSucceeded => $event->paymentId !== null && $event->receivableId !== null && $event->subtotal !== null && $event->commission !== null && $event->total !== null ? PaymentFact::succeeded($event->paymentId, $event->receivableId, $event->subtotal, $event->commission, $event->total) : null,
            EventKind::PaymentReversed => $event->paymentId !== null && $event->receivableId !== null && $event->subtotal !== null && $event->commission !== null && $event->total !== null ? PaymentFact::reversed($event->paymentId, $event->receivableId, $event->subtotal, $event->commission, $event->total) : null,
            EventKind::ReceivableExpired => $event->receivableId !== null ? PaymentFact::expired($event->receivableId) : null,
            EventKind::ReceivableCancelled => $event->receivableId !== null ? PaymentFact::cancelled($event->receivableId) : null,
            EventKind::ReceivableDeletionScheduled => $event->receivableId !== null ? PaymentFact::deletionScheduled($event->receivableId) : null,
            EventKind::ReceivableDeleted => $event->receivableId !== null ? PaymentFact::deleted($event->receivableId) : null,
            default => null,
        };
    }
}
