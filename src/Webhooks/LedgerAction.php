<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/** Qué hacer con el pedido tras consultar el libro de pagos. */
enum LedgerAction : string
{
    /** Pasar el hecho `succeeded` por la `Decision` (puede completar el pedido). */
    case ApplySucceeded = 'apply_succeeded';
    /** Pasar el hecho `reversed` por la `Decision` (`on-hold` + alerta, según el estado). */
    case ApplyReversal = 'apply_reversal';
    /** Registrar en el libro y NO tocar el pedido (la reversa llegó antes que el pago). */
    case RecordOnly = 'record_only';
    /** No hacer nada: ya estaba registrado o el neto del pago es «revertido». */
    case NoOp = 'no_op';
}
