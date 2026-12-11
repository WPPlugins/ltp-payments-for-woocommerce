<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * La decisión PURA sobre un pedido: «estado del pedido + cobro + hecho de LatinPay» → lista de acciones.
 *
 * No toca `WC_Order`, ni la base de datos, ni la red: se prueba sin WordPress. Implementa la tabla de §7.3 y las
 * situaciones de §7.8 del diseño. La política (D-4, FL19) es conservadora:
 *
 *  - un pedido cancelado, fallido o reembolsado NUNCA se resucita: nota + alerta;
 *  - un pago que no cuadra (importe o moneda distintos) NUNCA completa el pedido: `on-hold` + nota + alerta;
 *  - un pago sobre un pedido ya pagado deja nota «posible doble pago» + alerta y no toca el estado;
 *  - el plugin nunca reembolsa (FL13).
 *
 * Los importes se comparan en céntimos y contra el `subtotal` del hecho (el total del pedido); `total` y `commission`
 * no se comparan (§7.6).
 */
final class Decision
{
    /**
     * @param OrderSnapshot|null $order El pedido enlazado al cobro; `null` si no existe (papelera, borrado, huérfano).
     * @param ChargeSnapshot|null $charge El cobro local, si se conoce. Solo importa si fue reemplazado (§7.7).
     * @return list<Action> En el orden en que conviene aplicarlas (estado primero, luego nota y alerta).
     */
    public function decide(?\LTPPayments\WooCommerce\Orders\OrderSnapshot $order, ?\LTPPayments\WooCommerce\Orders\ChargeSnapshot $charge, \LTPPayments\WooCommerce\Orders\PaymentFact $fact): array
    {
        return match ($fact->type) {
            \LTPPayments\WooCommerce\Orders\PaymentFactType::Succeeded => $this->succeeded($order, $charge, $fact),
            \LTPPayments\WooCommerce\Orders\PaymentFactType::Reversed => $this->reversed($order, $fact),
            \LTPPayments\WooCommerce\Orders\PaymentFactType::Expired => $this->closing($order, \LTPPayments\WooCommerce\Orders\ActionReason::ChargeExpired, $fact),
            \LTPPayments\WooCommerce\Orders\PaymentFactType::Cancelled => $this->closing($order, \LTPPayments\WooCommerce\Orders\ActionReason::ChargeCancelled, $fact),
            // `receivable.deleted` se trata como una anulación: cancela el pedido que espera (FL12 sigue valiendo: solo cancela un
            // aviso de Core, nunca un cambio manual).
            \LTPPayments\WooCommerce\Orders\PaymentFactType::Deleted => $this->closing($order, \LTPPayments\WooCommerce\Orders\ActionReason::ChargeDeleted, $fact),
            \LTPPayments\WooCommerce\Orders\PaymentFactType::DeletionScheduled => $this->deletionScheduled($order, $fact),
        };
    }
    /** @return list<Action> */
    private function succeeded(?\LTPPayments\WooCommerce\Orders\OrderSnapshot $order, ?\LTPPayments\WooCommerce\Orders\ChargeSnapshot $charge, \LTPPayments\WooCommerce\Orders\PaymentFact $fact): array
    {
        $subtotal = $fact->subtotal ?? throw new \LogicException('Un pago exitoso sin subtotal no es un hecho válido.');
        $data = ['payment_id' => (string) $fact->paymentId, 'receivable_id' => $fact->receivableId, 'received' => self::describe($subtotal->toText(), $subtotal->currency())];
        // §7.8-10 y 13: no hay pedido. Solo se puede avisar al administrador.
        if ($order === null) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Alert, \LTPPayments\WooCommerce\Orders\ActionReason::PaymentWithoutOrder, $data)];
        }
        $data['order_status'] = $order->status->value;
        $data['expected'] = self::describe($order->total->toText(), $order->total->currency());
        // §7.3 y §7.8-3/4/6/15: nunca resucitar un pedido cerrado.
        if ($order->status->isClosed()) {
            return self::noteAndAlert(\LTPPayments\WooCommerce\Orders\ActionReason::PaymentOnClosedOrder, $data);
        }
        // §7.3 y §7.8-7: ya estaba pagado (por estado o a mano).
        if ($order->isAlreadyPaid()) {
            return self::noteAndAlert(\LTPPayments\WooCommerce\Orders\ActionReason::PossibleDoublePayment, $data);
        }
        // §7.3 y §7.8-1/8: importe o moneda distintos del pedido.
        if (!$subtotal->equals($order->total)) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Hold, \LTPPayments\WooCommerce\Orders\ActionReason::AmountMismatch, $data), new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Note, \LTPPayments\WooCommerce\Orders\ActionReason::AmountMismatch, $data), new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Alert, \LTPPayments\WooCommerce\Orders\ActionReason::AmountMismatch, $data)];
        }
        $actions = [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Complete, \LTPPayments\WooCommerce\Orders\ActionReason::PaymentConfirmed, ['transaction_id' => (string) $fact->paymentId] + $data)];
        // §7.8-5: se pagó el código reemplazado. Su pedido se completa porque el monto coincide, y se avisa.
        if ($charge !== null && $charge->state === \LTPPayments\WooCommerce\Orders\ChargeState::Superseded) {
            array_push($actions, ...self::noteAndAlert(\LTPPayments\WooCommerce\Orders\ActionReason::SupersededCodePaid, $data));
        }
        return $actions;
    }
    /** @return list<Action> */
    private function reversed(?\LTPPayments\WooCommerce\Orders\OrderSnapshot $order, \LTPPayments\WooCommerce\Orders\PaymentFact $fact): array
    {
        $data = ['payment_id' => (string) $fact->paymentId, 'receivable_id' => $fact->receivableId];
        if ($order === null) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Alert, \LTPPayments\WooCommerce\Orders\ActionReason::PaymentWithoutOrder, $data)];
        }
        $data['order_status'] = $order->status->value;
        if ($order->status->isClosed()) {
            return self::noteAndAlert(\LTPPayments\WooCommerce\Orders\ActionReason::ReversedOnClosedOrder, $data);
        }
        // Un pedido que espera (aunque alguien lo marcara pagado a mano) no cambia: solo el libro de pagos (§4.2).
        if ($order->status->isWaiting()) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Ignore, \LTPPayments\WooCommerce\Orders\ActionReason::ReversalBeforePayment, $data)];
        }
        if ($order->status === \LTPPayments\WooCommerce\Orders\OrderStatus::Processing) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Hold, \LTPPayments\WooCommerce\Orders\ActionReason::ReversedOnPaidOrder, $data), new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Note, \LTPPayments\WooCommerce\Orders\ActionReason::ReversedOnPaidOrder, $data), new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Alert, \LTPPayments\WooCommerce\Orders\ActionReason::ReversedOnPaidOrder, $data)];
        }
        // `completed`: ya se entregó. Solo nota y alerta.
        return self::noteAndAlert(\LTPPayments\WooCommerce\Orders\ActionReason::ReversedAfterDelivery, $data);
    }
    /**
     * `receivable.expired`, `receivable.cancelled` y `receivable.deleted`: lo ÚNICO que cancela un pedido de forma automática.
     *
     * @return list<Action>
     */
    private function closing(?\LTPPayments\WooCommerce\Orders\OrderSnapshot $order, \LTPPayments\WooCommerce\Orders\ActionReason $reason, \LTPPayments\WooCommerce\Orders\PaymentFact $fact): array
    {
        $data = ['receivable_id' => $fact->receivableId];
        if ($order === null) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Ignore, \LTPPayments\WooCommerce\Orders\ActionReason::NoOrder, $data)];
        }
        if ($order->isAlreadyPaid()) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Ignore, \LTPPayments\WooCommerce\Orders\ActionReason::OrderAlreadyPaid, $data)];
        }
        if (!$order->status->isWaiting()) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Ignore, \LTPPayments\WooCommerce\Orders\ActionReason::OrderAlreadyClosed, $data)];
        }
        return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Cancel, $reason, $data)];
    }
    /**
     * `receivable.deletion_scheduled`: el código ya no se reutiliza, pero el pedido NO se cancela todavía: entre este aviso y
     * `receivable.deleted` Core aún puede aceptar un pago (ventana de gracia). Se cancela recién con `receivable.deleted`.
     * Sin pedido, o con el pedido ya pagado o cerrado, no hay nada que marcar.
     *
     * @return list<Action>
     */
    private function deletionScheduled(?\LTPPayments\WooCommerce\Orders\OrderSnapshot $order, \LTPPayments\WooCommerce\Orders\PaymentFact $fact): array
    {
        $data = ['receivable_id' => $fact->receivableId];
        if ($order === null) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Ignore, \LTPPayments\WooCommerce\Orders\ActionReason::NoOrder, $data)];
        }
        if ($order->isAlreadyPaid()) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Ignore, \LTPPayments\WooCommerce\Orders\ActionReason::OrderAlreadyPaid, $data)];
        }
        if (!$order->status->isWaiting()) {
            return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Ignore, \LTPPayments\WooCommerce\Orders\ActionReason::OrderAlreadyClosed, $data)];
        }
        return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::MarkDeletionScheduled, \LTPPayments\WooCommerce\Orders\ActionReason::ChargeDeletionScheduled, $data)];
    }
    /**
     * @param array<string, string> $data
     * @return list<Action>
     */
    private static function noteAndAlert(\LTPPayments\WooCommerce\Orders\ActionReason $reason, array $data): array
    {
        return [new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Note, $reason, $data), new \LTPPayments\WooCommerce\Orders\Action(\LTPPayments\WooCommerce\Orders\ActionType::Alert, $reason, $data)];
    }
    private static function describe(string $amount, string $currency): string
    {
        return $amount . ' ' . $currency;
    }
}
