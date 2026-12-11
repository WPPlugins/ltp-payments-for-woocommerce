<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/** El estado de un evento en `ltp_payments_events` (diseño §4.1 y §5). */
enum EventState : string
{
    /** Llegó (y se respondió 200) pero su cobro aún no está enlazado a un pedido: se guarda crudo y se aplica al enlazar. */
    case PendingLink = 'pending_link';
    /** Procesado: el `EventStore` lo da por hecho y un reenvío se acepta con 200 sin reprocesar. */
    case Applied = 'applied';
    /** Aceptado y descartado a propósito (un tipo que no aplica, un aviso que ya no corresponde). */
    case Ignored = 'ignored';
    /** ¿Cuenta como «ya procesado» para el `EventStore`? */
    public function isProcessed(): bool
    {
        return $this === self::Applied || $this === self::Ignored;
    }
}
