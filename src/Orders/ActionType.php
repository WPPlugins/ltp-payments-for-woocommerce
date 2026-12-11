<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Lo que la decisión pide hacerle al pedido. La aplicación (WooCommerce) es de un adaptador. */
enum ActionType : string
{
    /** `payment_complete()` con el `payment_id` como `transaction_id`. */
    case Complete = 'complete';
    /** Pasar a `on-hold`. */
    case Hold = 'hold';
    /** Cancelar el pedido (y reponer stock). */
    case Cancel = 'cancel';
    /** Marcar el cobro como «borrado programado» (no se reutiliza) sin tocar el pedido, que sigue esperando. */
    case MarkDeletionScheduled = 'mark_deletion_scheduled';
    /** Dejar una nota en el pedido. */
    case Note = 'note';
    /** Levantar una alerta para el administrador (lista «Requiere atención»). */
    case Alert = 'alert';
    /** No tocar nada. */
    case Ignore = 'ignore';
}
