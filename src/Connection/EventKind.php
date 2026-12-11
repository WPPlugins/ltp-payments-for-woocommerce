<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Los eventos de LatinPay que le importan al plugin (DECISIONES §4.1). Cualquier otro llega como `Unknown` y se ignora. */
enum EventKind : string
{
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentReversed = 'payment.reversed';
    case ReceivableExpired = 'receivable.expired';
    case ReceivableCancelled = 'receivable.cancelled';
    /** Core programó el borrado diferido de una deuda `PENDING` (ventana de gracia de unos minutos): el código ya no se reutiliza. */
    case ReceivableDeletionScheduled = 'receivable.deletion_scheduled';
    /** Core borró la deuda (inmediato, o al vencer la ventana de gracia del borrado diferido): se trata como una anulación. */
    case ReceivableDeleted = 'receivable.deleted';
    case CredentialRevoked = 'store.credential_revoked';
    /** El aviso de prueba que Core envía después de «Conectar» (FL16). */
    case WebhookTest = 'webhook.test';
    case Unknown = 'unknown';
}
