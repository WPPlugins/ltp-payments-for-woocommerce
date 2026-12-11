<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\Clock;
/**
 * Metabox en el detalle del pedido en WooCommerce (diseño §7.1, §7.5, §7.8).
 * Muestra el código, monto, vigencia, estado del cobro y advertencia si el pedido está bloqueado contra cambios.
 */
final class OrderMetabox
{
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\ChargeRepository $charges, private readonly Clock $clock)
    {
    }
    public function registerHooks(): void
    {
        // VERIFICAR: hook add_meta_boxes para pedidos clásicos y HPOS en WooCommerce 8.2+
        add_action('add_meta_boxes', [$this, 'addMetaBox']);
    }
    public function addMetaBox(): void
    {
        $screens = ['shop_order'];
        // HPOS screen id si está activo
        if (function_exists('wc_get_page_screen_id')) {
            $screens[] = wc_get_page_screen_id('shop_order');
        }
        foreach (array_unique($screens) as $screen) {
            add_meta_box('ltp_payments_order_charge', __('LatinPay — Cobro', 'ltp-payments-for-woocommerce'), [$this, 'render'], $screen, 'side', 'default');
        }
    }
    /**
     * @param object|\WP_Post $postOrOrder
     */
    public function render(object $postOrOrder): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $orderId = 0;
        if (method_exists($postOrOrder, 'get_id')) {
            $orderId = (int) $postOrOrder->get_id();
        } elseif (isset($postOrOrder->ID)) {
            $orderId = (int) $postOrOrder->ID;
        }
        if ($orderId <= 0) {
            echo '<p>' . esc_html__('No se pudo identificar el pedido.', 'ltp-payments-for-woocommerce') . '</p>';
            return;
        }
        $charge = $this->charges->findByOrder($orderId);
        if ($charge === null) {
            echo '<p>' . esc_html__('No hay cobro de LatinPay asociado a este pedido.', 'ltp-payments-for-woocommerce') . '</p>';
            return;
        }
        $now = $this->clock->now();
        $isLive = $charge->isLive($now);
        echo '<div class="ltp-payments-metabox-content">';
        echo '<p><strong>' . esc_html__('Estado del cobro:', 'ltp-payments-for-woocommerce') . '</strong> ' . esc_html(self::stateLabel($charge->state)) . '</p>';
        if ($charge->lookupCode !== null) {
            echo '<p><strong>' . esc_html__('Código de pago:', 'ltp-payments-for-woocommerce') . '</strong> <code style="font-size:1.2em; font-weight:bold;">' . esc_html($charge->lookupCode) . '</code></p>';
        }
        echo '<p><strong>' . esc_html__('Monto emitido:', 'ltp-payments-for-woocommerce') . '</strong> ' . esc_html($charge->amount->toText() . ' ' . $charge->amount->currency()) . '</p>';
        echo '<p><strong>' . esc_html__('Vencimiento:', 'ltp-payments-for-woocommerce') . '</strong> ' . esc_html($charge->expiresAt->format('Y-m-d H:i:s')) . ' UTC</p>';
        if ($charge->receivableId !== null) {
            echo '<p><strong>' . esc_html__('ID de cobro (Core):', 'ltp-payments-for-woocommerce') . '</strong> <code>' . esc_html($charge->receivableId) . '</code></p>';
        }
        if ($isLive) {
            echo '<div style="background:#fff8e5; border-left:4px solid #ffba00; padding:8px 12px; margin-top:10px;">';
            echo '<p style="margin:0; font-size:0.9em;">' . esc_html(sprintf(
                /* translators: %s: monto del cobro vigente. */
                __('Este pedido tiene un código de cobro vigente emitido por %s. No se permite editar el total ni cancelarlo mientras el código pueda ser pagado.', 'ltp-payments-for-woocommerce'),
                $charge->amount->toText() . ' ' . $charge->amount->currency()
            )) . '</p>';
            echo '</div>';
        }
        echo '<p style="margin-top:10px; font-size:0.85em; color:#666;">' . esc_html__('Nota: El plugin no emite reembolsos de dinero automáticamente. Los reembolsos se gestionan fuera del plugin.', 'ltp-payments-for-woocommerce') . '</p>';
        echo '</div>';
    }
    private static function stateLabel(\LTPPayments\WooCommerce\Orders\ChargeState $state): string
    {
        return match ($state) {
            \LTPPayments\WooCommerce\Orders\ChargeState::Creating => __('Creando cobro...', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ChargeState::Active => __('Activo (pendiente de pago)', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ChargeState::Paid => __('Pagado', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ChargeState::DeletionScheduled => __('Borrado programado en LatinPay', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ChargeState::Expired => __('Vencido', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ChargeState::Cancelled => __('Anulado en LatinPay', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ChargeState::Superseded => __('Reemplazado por otro pedido', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ChargeState::Mismatch => __('Desajustado (total modificado)', 'ltp-payments-for-woocommerce'),
        };
    }
}
