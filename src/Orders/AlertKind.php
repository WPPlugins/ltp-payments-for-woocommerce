<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * Los casos que aparecen en «Requiere atención» (diseño §4.3 y §7.8). Es un código estable: el texto lo pone
 * {@see AlertMessages}. Los primeros ocho son los motivos de {@see Decision} que piden una alerta (mismo valor que su
 * {@see ActionReason}); el resto nace en el ciclo de vida del pedido, en la prevención de cambios o al crear el cobro.
 */
enum AlertKind : string
{
    case AmountMismatch = 'amount_mismatch';
    case PossibleDoublePayment = 'possible_double_payment';
    case PaymentOnClosedOrder = 'payment_on_closed_order';
    case PaymentWithoutOrder = 'payment_without_order';
    case SupersededCodePaid = 'superseded_code_paid';
    case ReversedOnPaidOrder = 'reversed_on_paid_order';
    case ReversedAfterDelivery = 'reversed_after_delivery';
    case ReversedOnClosedOrder = 'reversed_on_closed_order';
    /** El código venció y no llegó ni el pago ni `receivable.expired`: el pedido sigue esperando (D-25). */
    case ExpiredUnconfirmed = 'expired_unconfirmed';
    /** El total o la moneda del pedido cambió con un cobro vigente (prevención, capa 3). */
    case ChargeMismatch = 'charge_mismatch';
    /** El pedido se cerró (cancelado, fallido, reembolsado, papelera) con un cobro vigente, por código ajeno. */
    case OrderClosedWithLiveCharge = 'order_closed_live_charge';
    /** Core rechazó crear el cobro por demasiadas peticiones. */
    case CreationRateLimited = 'creation_rate_limited';
    /** Core rechazó crear el cobro por un cupo de la tienda. */
    case CreationLimitExceeded = 'creation_limit_exceeded';
    /** No se pudo crear el cobro (error inesperado o no disponible). */
    case CreationUnavailable = 'creation_unavailable';
    /** Core rechazó la credencial al crear el cobro: hay que reconectar. */
    case CreationNeedsReconnect = 'creation_needs_reconnect';
    /** El `merchant_reference` del aviso no coincide con el del cobro: el pedido no se completó. */
    case ReferenceMismatch = 'merchant_reference_mismatch';
    /** Llegó un pago de un cobro no pagado con la tienda desconectada. */
    case PaymentWhileDisconnected = 'payment_while_disconnected';
    /** Un aviso sin enlazar lleva más de 24 h sin aplicarse (se reintenta en el mantenimiento diario). */
    case OrphanEventStale = 'orphan_event_stale';
    /** El alerta que corresponde a un motivo de {@see Decision}, o `null` si ese motivo no es una alerta. */
    public static function fromReason(\LTPPayments\WooCommerce\Orders\ActionReason $reason): ?self
    {
        return self::tryFrom($reason->value);
    }
}
