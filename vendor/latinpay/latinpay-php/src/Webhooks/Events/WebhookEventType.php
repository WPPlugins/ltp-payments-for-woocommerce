<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/**
 * Los tipos de evento que LatinPay envía hoy. Un tipo que no esté aquí NO es un error: se entrega como
 * {@see UnknownEvent} para que el SDK siga siendo compatible hacia adelante.
 */
enum WebhookEventType : string
{
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentReversed = 'payment.reversed';
    case ReceivableCreated = 'receivable.created';
    case ReceivableExpired = 'receivable.expired';
    case ReceivableDeletionScheduled = 'receivable.deletion_scheduled';
    case ReceivableDeleted = 'receivable.deleted';
    case ReceivableCancelled = 'receivable.cancelled';
    case ReceivableReactivated = 'receivable.reactivated';
    case WebhookTest = 'webhook.test';
}
