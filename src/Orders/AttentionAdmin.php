<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * Pantalla de administración «Requiere atención» (diseño §4.3, §7.8, F5).
 * Lista los casos que requieren revisión humana (sin sondeo ni «Verificar pago»).
 */
final class AttentionAdmin
{
    public const PAGE_SLUG = 'ltp-payments-attention';
    public const ACTION_REVIEW = 'admin_post_ltp_payments_review_alert';
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\AlertLog $alerts)
    {
    }
    public function registerHooks(): void
    {
        // VERIFICAR: hook admin_menu para registrar submenu bajo WooCommerce
        add_action('admin_menu', [$this, 'registerMenu']);
        // VERIFICAR: hook admin_post para procesar la revisión de una alerta
        add_action(self::ACTION_REVIEW, [$this, 'handleReviewAlert']);
    }
    public function registerMenu(): void
    {
        $openCount = $this->alerts->countOpen();
        $badge = $openCount > 0 ? ' <span class="update-plugins count-' . $openCount . '"><span class="plugin-count">' . $openCount . '</span></span>' : '';
        add_submenu_page('woocommerce', __('Requiere atención — LTP Payments', 'ltp-payments-for-woocommerce'), __('Alertas LTP Payments', 'ltp-payments-for-woocommerce') . $badge, 'manage_woocommerce', self::PAGE_SLUG, [$this, 'renderPage']);
    }
    public function renderPage(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('No tienes permisos para ver esta página.', 'ltp-payments-for-woocommerce'));
        }
        $openAlerts = $this->alerts->open();
        $closedAlerts = $this->alerts->recentlyClosed();
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('LTP Payments — Requiere atención', 'ltp-payments-for-woocommerce') . '</h1>';
        echo '<p>' . esc_html__('Casos detectados localmente que requieren revisión manual del comerciante (pagos fuera de lo esperado, códigos vencidos sin confirmación, etc.). Este listado no realiza consultas externas a LatinPay.', 'ltp-payments-for-woocommerce') . '</p>';
        // Solo decide si se muestra el aviso de éxito tras la redirección; no cambia nada.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['reviewed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Alerta marcada como revisada.', 'ltp-payments-for-woocommerce') . '</p></div>';
        }
        /* translators: %d: cantidad de casos abiertos. */
        echo '<h2>' . esc_html(sprintf(__('Casos abiertos (%d)', 'ltp-payments-for-woocommerce'), count($openAlerts))) . '</h2>';
        if ($openAlerts === []) {
            echo '<p>' . esc_html__('No hay casos pendientes de atención.', 'ltp-payments-for-woocommerce') . '</p>';
        } else {
            echo '<table class="widefat fixed striped">';
            echo '<thead><tr>';
            echo '<th style="width:60px;">ID</th>';
            echo '<th>' . esc_html__('Tipo', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th style="width:90px;">' . esc_html__('Pedido', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th>' . esc_html__('Detalles', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th style="width:160px;">' . esc_html__('Fecha (UTC)', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th style="width:260px;">' . esc_html__('Acción de revisión', 'ltp-payments-for-woocommerce') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($openAlerts as $alert) {
                $orderLink = $alert->orderId !== null ? '<a href="' . esc_url(admin_url('post.php?post=' . $alert->orderId . '&action=edit')) . '">#' . esc_html((string) $alert->orderId) . '</a>' : '—';
                echo '<tr>';
                echo '<td>' . esc_html((string) $alert->id) . '</td>';
                echo '<td><strong>' . esc_html(\LTPPayments\WooCommerce\Orders\AlertMessages::title($alert->kind)) . '</strong></td>';
                echo '<td>' . wp_kses($orderLink, ['a' => ['href' => []]]) . '</td>';
                echo '<td>' . esc_html(\LTPPayments\WooCommerce\Orders\AlertMessages::description($alert->kind, $alert->details)) . '</td>';
                echo '<td>' . esc_html($alert->createdAt->format('Y-m-d H:i:s')) . '</td>';
                echo '<td>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex; gap:6px;">';
                if (function_exists('wp_nonce_field')) {
                    wp_nonce_field('ltp_payments_review_alert_' . $alert->id);
                }
                echo '<input type="hidden" name="action" value="ltp_payments_review_alert">';
                echo '<input type="hidden" name="alert_id" value="' . esc_attr((string) $alert->id) . '">';
                echo '<input type="text" name="review_note" placeholder="' . esc_attr__('Nota de auditoría...', 'ltp-payments-for-woocommerce') . '" required style="font-size:12px; width:150px;">';
                echo '<button type="submit" class="button button-small button-primary">' . esc_html__('Revisar', 'ltp-payments-for-woocommerce') . '</button>';
                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        if ($closedAlerts !== []) {
            echo '<h2 style="margin-top:40px;">' . esc_html__('Últimos casos cerrados', 'ltp-payments-for-woocommerce') . '</h2>';
            echo '<table class="widefat fixed striped">';
            echo '<thead><tr>';
            echo '<th style="width:60px;">ID</th>';
            echo '<th>' . esc_html__('Tipo', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th style="width:90px;">' . esc_html__('Pedido', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th>' . esc_html__('Estado', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th>' . esc_html__('Nota de revisión', 'ltp-payments-for-woocommerce') . '</th>';
            echo '<th style="width:160px;">' . esc_html__('Fecha revisión', 'ltp-payments-for-woocommerce') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($closedAlerts as $alert) {
                echo '<tr>';
                echo '<td>' . esc_html((string) $alert->id) . '</td>';
                echo '<td>' . esc_html(\LTPPayments\WooCommerce\Orders\AlertMessages::title($alert->kind)) . '</td>';
                echo '<td>' . esc_html($alert->orderId !== null ? '#' . $alert->orderId : '—') . '</td>';
                echo '<td>' . esc_html($alert->state === \LTPPayments\WooCommerce\Orders\AlertState::Reviewed ? __('Revisado', 'ltp-payments-for-woocommerce') : __('Resuelto', 'ltp-payments-for-woocommerce')) . '</td>';
                echo '<td>' . esc_html($alert->reviewNote ?? '—') . '</td>';
                echo '<td>' . esc_html($alert->reviewedAt?->format('Y-m-d H:i:s') ?? '—') . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }
    public function handleReviewAlert(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('No tienes permisos para realizar esta acción.', 'ltp-payments-for-woocommerce'));
        }
        // El ID de la alerta forma parte de la acción del nonce: se lee (como entero) antes de verificarlo.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $alertId = isset($_POST['alert_id']) ? absint(wp_unslash($_POST['alert_id'])) : 0;
        check_admin_referer('ltp_payments_review_alert_' . $alertId);
        $note = isset($_POST['review_note']) ? sanitize_textarea_field(wp_unslash($_POST['review_note'])) : '';
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 1;
        $this->alerts->review($alertId, $userId, $note);
        $redirect = admin_url('admin.php?page=' . self::PAGE_SLUG . '&reviewed=1');
        if (function_exists('wp_safe_redirect')) {
            wp_safe_redirect($redirect);
            exit;
        }
    }
}
