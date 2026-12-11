<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/**
 * Las reglas del libro de pagos (diseño §4.2, FL4): resuelven el ORDEN de los eventos sin hora.
 *
 * Los eventos del SDK no traen timestamp, así que no se ordenan por tiempo sino por el estado de cada `payment_id`:
 *
 * | llega      | estado previo | resultado                                                  |
 * |------------|---------------|------------------------------------------------------------|
 * | succeeded  | ninguno       | registrar `succeeded` y pasar por la `Decision`            |
 * | reversed   | succeeded     | registrar `reversed` y pasar por la `Decision`             |
 * | reversed   | ninguno       | registrar `reversed`; el pedido NO se toca                 |
 * | succeeded  | reversed      | no-op: el neto es «revertido»; nota informativa            |
 *
 * Un pago nuevo y legítimo trae otro `payment_id`, así que no se confunde con el revertido. Un mismo estado repetido
 * (otro evento con el mismo `payment_id`) es un no-op silencioso; el aviso duplicado exacto ya lo corta el `EventStore`.
 */
final class PaymentLedgerRules
{
    public function evaluate(?\LTPPayments\WooCommerce\Webhooks\LedgerEntry $previous, \LTPPayments\WooCommerce\Webhooks\LedgerEntry $incoming): \LTPPayments\WooCommerce\Webhooks\LedgerVerdict
    {
        return match (\true) {
            $previous === null && $incoming === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Succeeded => new \LTPPayments\WooCommerce\Webhooks\LedgerVerdict(\LTPPayments\WooCommerce\Webhooks\LedgerAction::ApplySucceeded, \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Succeeded),
            $previous === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Succeeded && $incoming === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Reversed => new \LTPPayments\WooCommerce\Webhooks\LedgerVerdict(\LTPPayments\WooCommerce\Webhooks\LedgerAction::ApplyReversal, \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Reversed),
            $previous === null && $incoming === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Reversed => new \LTPPayments\WooCommerce\Webhooks\LedgerVerdict(\LTPPayments\WooCommerce\Webhooks\LedgerAction::RecordOnly, \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Reversed),
            $previous === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Reversed && $incoming === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Succeeded => new \LTPPayments\WooCommerce\Webhooks\LedgerVerdict(\LTPPayments\WooCommerce\Webhooks\LedgerAction::NoOp, null, noteForOrder: \true),
            // El mismo estado otra vez (succeeded→succeeded, reversed→reversed): ya estaba registrado.
            default => new \LTPPayments\WooCommerce\Webhooks\LedgerVerdict(\LTPPayments\WooCommerce\Webhooks\LedgerAction::NoOp, null),
        };
    }
}
