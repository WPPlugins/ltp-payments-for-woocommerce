<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Money\Money;
/**
 * Aplica las acciones de {@see Decision} al pedido de WooCommerce usando SOLO la API oficial de WooCommerce
 * (CRUD de `WC_Order`, `payment_complete`, notas, `wc_reduce_stock_levels`, `wc_increase_stock_levels`),
 * compatible con HPOS (sin meta directo). Bajo el cerrojo por pedido de {@see ChargeRepository}.
 */
final class OrderLifecycle
{
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\ChargeRepository $charges, private readonly \LTPPayments\WooCommerce\Orders\AlertLog $alerts, private readonly Clock $clock)
    {
    }
    /**
     * Construye el snapshot que necesita {@see Decision} a partir del pedido de WooCommerce.
     *
     * @param object $order Instancia de `WC_Order`.
     */
    public function snapshot(object $order): \LTPPayments\WooCommerce\Orders\OrderSnapshot
    {
        $statusSlug = method_exists($order, 'get_status') ? (string) $order->get_status() : 'pending';
        // Un estado que no es de los siete (uno personalizado de otro plugin) se trata como cerrado: un pago sobre él
        // deja nota y alerta en vez de completarse a ciegas. La papelera la filtra antes el receptor de avisos.
        $status = \LTPPayments\WooCommerce\Orders\OrderStatus::fromSlug($statusSlug) ?? \LTPPayments\WooCommerce\Orders\OrderStatus::Cancelled;
        $totalRaw = method_exists($order, 'get_total') ? (string) $order->get_total() : '0.00';
        $currency = method_exists($order, 'get_currency') ? (string) $order->get_currency() : 'PEN';
        $total = Money::fromWooCommerceTotal($totalRaw, $currency);
        $isPaid = method_exists($order, 'is_paid') ? (bool) $order->is_paid() : \false;
        return new \LTPPayments\WooCommerce\Orders\OrderSnapshot($status, $total, $isPaid);
    }
    /**
     * Lo que queda tras cobrar un pedido, idempotente: el cobro pasa a `paid`, se borran los datos del pagador (el cuerpo
     * enviado y el documento guardado en el pedido) y se cierran sus alertas. Lo usa también el receptor cuando el pago ya se
     * había aplicado al pedido pero el resto no llegó a terminar (un fallo a medias que Core reintenta).
     *
     * @param object|null $order `WC_Order`, para borrar el documento guardado en él.
     */
    public function finishPaid(?object $order, int $orderId): void
    {
        $now = $this->clock->now();
        $this->charges->markState($orderId, \LTPPayments\WooCommerce\Orders\ChargeState::Paid, $now);
        $this->charges->purgeRequest($orderId, $now);
        if ($order !== null) {
            \LTPPayments\WooCommerce\Orders\PayerDocument::forget($order);
        }
        $this->alerts->resolveForOrder($orderId);
    }
    /**
     * Aplica la acción resultante de {@see Decision}.
     *
     * @param object|null $order `WC_Order` o `null` si no hay pedido local (p. ej. pago huérfano).
     */
    public function apply(?object $order, \LTPPayments\WooCommerce\Orders\Action $action, ?string $receivableId = null, ?string $paymentId = null): void
    {
        $now = $this->clock->now();
        $orderId = $order !== null && method_exists($order, 'get_id') ? (int) $order->get_id() : null;
        $note = \LTPPayments\WooCommerce\Orders\AlertMessages::orderNote($action);
        switch ($action->type) {
            case \LTPPayments\WooCommerce\Orders\ActionType::Complete:
                if ($order !== null) {
                    if (method_exists($order, 'payment_complete')) {
                        $order->payment_complete($paymentId ?? '');
                    }
                    if (method_exists($order, 'add_order_note')) {
                        $order->add_order_note($note);
                    }
                }
                if ($orderId !== null) {
                    $this->finishPaid($order, $orderId);
                }
                if ($action->reason === \LTPPayments\WooCommerce\Orders\ActionReason::SupersededCodePaid) {
                    $this->alerts->raise(\LTPPayments\WooCommerce\Orders\AlertKind::SupersededCodePaid, $orderId, $receivableId, $paymentId, $action->data);
                }
                break;
            case \LTPPayments\WooCommerce\Orders\ActionType::Hold:
                if ($order !== null && method_exists($order, 'update_status')) {
                    $order->update_status('on-hold', $note);
                }
                $alertKind = \LTPPayments\WooCommerce\Orders\AlertKind::fromReason($action->reason);
                if ($alertKind !== null) {
                    $this->alerts->raise($alertKind, $orderId, $receivableId, $paymentId, $action->data);
                }
                break;
            case \LTPPayments\WooCommerce\Orders\ActionType::Cancel:
                if ($order !== null) {
                    if (method_exists($order, 'update_status')) {
                        $order->update_status('cancelled', $note);
                    }
                    if (function_exists('wc_increase_stock_levels') && $orderId !== null) {
                        wc_increase_stock_levels($orderId);
                    }
                }
                if ($orderId !== null) {
                    // «Anulado por Core» (cancelado o borrado) se distingue de «vencido por plazo».
                    $closedAs = match ($action->reason) {
                        \LTPPayments\WooCommerce\Orders\ActionReason::ChargeCancelled, \LTPPayments\WooCommerce\Orders\ActionReason::ChargeDeleted => \LTPPayments\WooCommerce\Orders\ChargeState::Cancelled,
                        default => \LTPPayments\WooCommerce\Orders\ChargeState::Expired,
                    };
                    $this->charges->markState($orderId, $closedAs, $now);
                    $this->alerts->resolveForOrder($orderId, [\LTPPayments\WooCommerce\Orders\AlertKind::ExpiredUnconfirmed]);
                }
                break;
            case \LTPPayments\WooCommerce\Orders\ActionType::MarkDeletionScheduled:
                // El pedido sigue «En espera» (FL12): solo el cobro deja de ser reutilizable. Se cancela con `receivable.deleted`.
                // Un aviso repetido (otro `event_id` por el mismo cobro) no vuelve a dejar la nota.
                $alreadyScheduled = $orderId !== null && $this->charges->findByOrder($orderId)?->state === \LTPPayments\WooCommerce\Orders\ChargeState::DeletionScheduled;
                if ($orderId !== null) {
                    $this->charges->markDeletionScheduled($orderId, $now);
                }
                if (!$alreadyScheduled && $order !== null && method_exists($order, 'add_order_note')) {
                    $order->add_order_note($note);
                }
                break;
            case \LTPPayments\WooCommerce\Orders\ActionType::Note:
                if ($order !== null && method_exists($order, 'add_order_note')) {
                    $order->add_order_note($note);
                }
                break;
            case \LTPPayments\WooCommerce\Orders\ActionType::Alert:
                if ($order !== null && method_exists($order, 'add_order_note')) {
                    $order->add_order_note($note);
                }
                $alertKind = \LTPPayments\WooCommerce\Orders\AlertKind::fromReason($action->reason);
                if ($alertKind !== null) {
                    $this->alerts->raise($alertKind, $orderId, $receivableId, $paymentId, $action->data);
                }
                break;
            case \LTPPayments\WooCommerce\Orders\ActionType::Ignore:
                // No-op
                break;
        }
    }
}
