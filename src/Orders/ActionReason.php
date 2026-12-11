<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * Por qué se decide algo. Es un código estable (no un texto): el adaptador lo traduce a la nota del pedido y a la
 * alerta. Cada caso corresponde a una fila de §7.3 o a una situación de §7.8 del diseño.
 */
enum ActionReason : string
{
    /** §7.3: pago por el importe del pedido, en un pedido que espera. */
    case PaymentConfirmed = 'payment_confirmed';
    /** §7.3 y §7.8-1/8: `subtotal` o moneda distintos del pedido. */
    case AmountMismatch = 'amount_mismatch';
    /** §7.3 y §7.8-7: el pedido ya estaba pagado. */
    case PossibleDoublePayment = 'possible_double_payment';
    /** §7.3 y §7.8-3/4/6/15: el pedido está cancelado, fallido o reembolsado; no se resucita. */
    case PaymentOnClosedOrder = 'payment_on_closed_order';
    /** §7.8-10/13: no hay pedido para este pago. */
    case PaymentWithoutOrder = 'payment_without_order';
    /** §7.8-5: se pagó el código reemplazado; su pedido se completa y se avisa del posible doble cobro. */
    case SupersededCodePaid = 'superseded_code_paid';
    /** §7.3: reversa sobre un pedido que espera: solo libro de pagos. */
    case ReversalBeforePayment = 'reversal_before_payment';
    /** §7.3: reversa sobre un pedido en `processing`. */
    case ReversedOnPaidOrder = 'reversed_on_paid_order';
    /** §7.3: reversa sobre un pedido `completed` (ya se entregó). */
    case ReversedAfterDelivery = 'reversed_after_delivery';
    /** Reversa sobre un pedido cancelado, fallido o reembolsado (no está en §7.3; se trata como §7.8-3). */
    case ReversedOnClosedOrder = 'reversed_on_closed_order';
    /** §7.3: `receivable.expired`. */
    case ChargeExpired = 'charge_expired';
    /** §7.3: `receivable.cancelled`. */
    case ChargeCancelled = 'charge_cancelled';
    /** `receivable.deleted`: Core borró la deuda; se trata igual que una anulación. */
    case ChargeDeleted = 'charge_deleted';
    /** `receivable.deletion_scheduled`: borrado diferido programado; el código ya no se reutiliza y el pedido sigue esperando. */
    case ChargeDeletionScheduled = 'charge_deletion_scheduled';
    /** Vencimiento o cancelación de un cobro cuyo pedido ya está pagado: no se cancela nada. */
    case OrderAlreadyPaid = 'order_already_paid';
    /** Vencimiento o cancelación de un cobro cuyo pedido ya está cerrado. */
    case OrderAlreadyClosed = 'order_already_closed';
    /** El aviso no corresponde a ningún pedido y no hay nada que hacer. */
    case NoOrder = 'no_order';
    /** El `merchant_reference` del aviso no es el del cobro guardado: no se completa, el pedido queda en espera. */
    case ReferenceMismatch = 'merchant_reference_mismatch';
    /** Llegó un pago de un cobro no pagado con la tienda desconectada: se aplica igual, pero se avisa. */
    case PaymentWhileDisconnected = 'payment_while_disconnected';
    /** Un aviso guardado sin enlazar (`pending_link`) lleva más de 24 h sin poder aplicarse. */
    case OrphanEventStale = 'orphan_event_stale';
}
