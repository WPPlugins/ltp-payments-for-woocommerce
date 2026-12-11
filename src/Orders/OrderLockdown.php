<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Money\Money;
/**
 * Prevención en tres capas (diseño §7.1, D-19) mientras haya un cobro vigente sin pagar.
 * 1. Administrador: el pedido no es editable y no se puede cancelar desde admin ni cliente.
 * 2. API REST: se rechaza con error un cambio de total, moneda o cancelación.
 * 3. Detección en guardado: si otro código cambia el total o cierra el pedido, marca desajuste y alerta sin romper.
 */
final class OrderLockdown
{
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\ChargeRepository $charges, private readonly \LTPPayments\WooCommerce\Orders\AlertLog $alerts, private readonly Clock $clock)
    {
    }
    public function registerHooks(): void
    {
        // VERIFICAR: hook wc_order_is_editable en WooCommerce 8.2+
        add_filter('wc_order_is_editable', [$this, 'filterIsEditable'], 10, 2);
        // VERIFICAR: hook woocommerce_valid_order_statuses_for_cancel en WooCommerce 8.2+
        add_filter('woocommerce_valid_order_statuses_for_cancel', [$this, 'filterValidCancelStatuses'], 10, 2);
        // VERIFICAR: filtro de REST API woocommerce_rest_pre_insert_shop_order_object en WooCommerce 8.2+
        add_filter('woocommerce_rest_pre_insert_shop_order_object', [$this, 'filterRestPreInsert'], 10, 3);
        // VERIFICAR: hook woocommerce_before_order_object_save en WooCommerce 8.2+ (HPOS y CPT)
        add_action('woocommerce_before_order_object_save', [$this, 'onBeforeOrderSave'], 10, 2);
    }
    /**
     * @param bool $isEditable
     * @param object|null $order
     */
    public function filterIsEditable(bool $isEditable, ?object $order = null): bool
    {
        if ($order === null || !method_exists($order, 'get_id')) {
            return $isEditable;
        }
        $orderId = (int) $order->get_id();
        if ($orderId <= 0) {
            return $isEditable;
        }
        $charge = $this->charges->findByOrder($orderId);
        if ($charge !== null && $charge->isLive($this->clock->now())) {
            return \false;
        }
        return $isEditable;
    }
    /**
     * @param list<string> $statuses
     * @param object|null $order
     * @return list<string>
     */
    public function filterValidCancelStatuses(array $statuses, ?object $order = null): array
    {
        if ($order === null || !method_exists($order, 'get_id')) {
            return $statuses;
        }
        $orderId = (int) $order->get_id();
        if ($orderId <= 0) {
            return $statuses;
        }
        $charge = $this->charges->findByOrder($orderId);
        if ($charge !== null && $charge->isLive($this->clock->now())) {
            return [];
        }
        return $statuses;
    }
    /**
     * @param object $order
     * @param object $request
     * @param bool $creating
     * @return object|\WP_Error
     */
    public function filterRestPreInsert(object $order, object $request, bool $creating): object
    {
        if ($creating || !method_exists($order, 'get_id')) {
            return $order;
        }
        $orderId = (int) $order->get_id();
        if ($orderId <= 0) {
            return $order;
        }
        $charge = $this->charges->findByOrder($orderId);
        if ($charge === null || !$charge->isLive($this->clock->now())) {
            return $order;
        }
        // Si se intenta modificar total, moneda o pasar a cancelado
        $hasTotalChange = method_exists($request, 'has_param') && $request->has_param('total');
        $hasCurrencyChange = method_exists($request, 'has_param') && $request->has_param('currency');
        $newStatus = method_exists($request, 'get_param') ? (string) $request->get_param('status') : '';
        if ($hasTotalChange || $hasCurrencyChange || $newStatus === 'cancelled') {
            if (class_exists('\WP_Error')) {
                return new \WP_Error('ltp_payments_order_locked', __('El pedido tiene un código de cobro de LatinPay activo y no puede modificarse ni cancelarse.', 'ltp-payments-for-woocommerce'), ['status' => 400]);
            }
        }
        return $order;
    }
    /**
     * @param object $order
     * @param object|null $dataStore
     */
    public function onBeforeOrderSave(object $order, ?object $dataStore = null): void
    {
        if (!method_exists($order, 'get_id')) {
            return;
        }
        $orderId = (int) $order->get_id();
        if ($orderId <= 0) {
            return;
        }
        $charge = $this->charges->findByOrder($orderId);
        if ($charge === null || !$charge->isLive($this->clock->now())) {
            return;
        }
        // Si ya está en mismatch o paid no duplicamos alertas
        if ($charge->state === \LTPPayments\WooCommerce\Orders\ChargeState::Mismatch || $charge->state === \LTPPayments\WooCommerce\Orders\ChargeState::Paid) {
            return;
        }
        $now = $this->clock->now();
        $statusSlug = method_exists($order, 'get_status') ? (string) $order->get_status() : '';
        $totalRaw = method_exists($order, 'get_total') ? (string) $order->get_total() : '0.00';
        $currency = method_exists($order, 'get_currency') ? (string) $order->get_currency() : 'PEN';
        $orderTotal = Money::fromWooCommerceTotal($totalRaw, $currency);
        // Comprobar si cambió el total o la moneda
        $amountChanged = !$orderTotal->equals($charge->amount);
        // Comprobar si se cerró el pedido a la fuerza
        $orderStatus = \LTPPayments\WooCommerce\Orders\OrderStatus::fromSlug($statusSlug);
        $orderClosed = $orderStatus !== null && $orderStatus->isClosed();
        if ($amountChanged || $orderClosed) {
            $this->charges->markState($orderId, \LTPPayments\WooCommerce\Orders\ChargeState::Mismatch, $now);
            if ($amountChanged) {
                if (method_exists($order, 'add_order_note')) {
                    $order->add_order_note(sprintf(
                        /* translators: 1: nuevo total del pedido, 2: monto del cobro vigente. */
                        __('LatinPay [Alerta]: Se modificó el importe del pedido (nuevo: %1$s, cobro activo: %2$s). El código de pago queda desajustado.', 'ltp-payments-for-woocommerce'),
                        $orderTotal->toText() . ' ' . $orderTotal->currency(),
                        $charge->amount->toText() . ' ' . $charge->amount->currency()
                    ));
                }
                $this->alerts->raise(\LTPPayments\WooCommerce\Orders\AlertKind::ChargeMismatch, $orderId, $charge->receivableId, null, ['expected' => $charge->amount->toText() . ' ' . $charge->amount->currency(), 'received' => $orderTotal->toText() . ' ' . $orderTotal->currency()]);
            }
            if ($orderClosed) {
                if (method_exists($order, 'add_order_note')) {
                    $order->add_order_note(__('LatinPay [Alerta]: El pedido fue cerrado o cancelado mientras existía un código de cobro de LatinPay activo.', 'ltp-payments-for-woocommerce'));
                }
                $this->alerts->raise(\LTPPayments\WooCommerce\Orders\AlertKind::OrderClosedWithLiveCharge, $orderId, $charge->receivableId, null, ['status' => $statusSlug]);
            }
        }
    }
}
