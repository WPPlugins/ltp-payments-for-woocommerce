<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * El pegamento fino con el administrador de WordPress para la conexión: «Conectar», el retorno del Portal, el código pegado
 * a mano (contingencia), «Desconectar» y los avisos. La lógica está en {@see ConnectFlow}, {@see Disconnection},
 * {@see ConnectionNotice} y {@see ConnectionMessages}, que se prueban sin WordPress; aquí solo hay capacidades, nonces,
 * redirecciones e impresión escapada.
 *
 * Seguridad: TODAS las acciones exigen `manage_woocommerce` y el nonce propio de cada acción (`check_admin_referer`). El
 * retorno del Portal (`redirect_uri`) es `admin-post.php?action=ltp_payments_connect_return&_wpnonce=…`: además del `state` de
 * OAuth, que comprueba el SDK en tiempo constante, exige la sesión y el nonce del mismo administrador que empezó.
 * «Conectar» y «Desconectar» son enlaces con nonce (no formularios) porque también se muestran dentro del formulario de ajustes
 * de WooCommerce, y los formularios no se anidan.
 */
final class ConnectionAdmin
{
    public const CAPABILITY = 'manage_woocommerce';
    public const DISCONNECT_ACTION = 'ltp_payments_disconnect';
    public const CONNECT_ACTION = 'ltp_payments_connect';
    public const RETURN_ACTION = 'ltp_payments_connect_return';
    public const CODE_ACTION = 'ltp_payments_connect_code';
    /** El campo del formulario de contingencia donde se pega el código. */
    public const CODE_FIELD = 'ltp_payments_code';
    public const RESULT_PARAM = 'ltp_payments_result';
    /**
     * @param \Closure(): string $returnPage La página del administrador adonde se vuelve tras cada acción (la de `Settings`).
     * @param \Closure(): string $webhookUrl La ruta REST del receptor de webhooks (la de `Webhooks`, WC6).
     */
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\Disconnection $disconnection, private readonly \LTPPayments\WooCommerce\Connection\ConnectFlow $flow, private readonly \LTPPayments\WooCommerce\Connection\LatinPayAccess $access, private readonly \LTPPayments\WooCommerce\Connection\PortalEndpoints $portal, private readonly \Closure $returnPage, private readonly \Closure $webhookUrl)
    {
    }
    public function register(): void
    {
        \add_action('admin_post_' . self::DISCONNECT_ACTION, [$this, 'handleDisconnect']);
        \add_action('admin_post_' . self::CONNECT_ACTION, [$this, 'handleConnect']);
        \add_action('admin_post_' . self::RETURN_ACTION, [$this, 'handleReturn']);
        \add_action('admin_post_' . self::CODE_ACTION, [$this, 'handleCode']);
        \add_action('admin_notices', [$this, 'renderNotices']);
    }
    public static function disconnectUrl(): string
    {
        return self::actionUrl(self::DISCONNECT_ACTION);
    }
    public static function connectUrl(): string
    {
        return self::actionUrl(self::CONNECT_ACTION);
    }
    /** Adonde vuelve el navegador desde el Portal. Sin escapar (`&` tal cual): el Portal la compara byte a byte en el canje. */
    public static function returnUrl(): string
    {
        return self::actionUrl(self::RETURN_ACTION);
    }
    /** Los campos ocultos del formulario de contingencia (`action` y nonce); se envía por POST a `admin-post.php`. */
    public static function codeFormFields(): array
    {
        return ['action' => self::CODE_ACTION, '_wpnonce' => \wp_create_nonce(self::CODE_ACTION)];
    }
    public static function codeFormAction(): string
    {
        return \admin_url('admin-post.php');
    }
    /** «Desconectar»: local, sin llamar a Core (FL14). */
    public function handleDisconnect(): void
    {
        $this->authorize(self::DISCONNECT_ACTION);
        $this->disconnection->run();
        $this->redirect('disconnected');
    }
    /** «Conectar» / «Reconectar»: guarda el estado pendiente de este administrador y lo lleva al Portal. */
    public function handleConnect(): void
    {
        $this->authorize(self::CONNECT_ACTION);
        $result = $this->flow->begin(\get_current_user_id(), $this->addresses());
        if ($result instanceof \LTPPayments\WooCommerce\Connection\ConnectResult) {
            $this->redirect($result->value);
        }
        // El Portal es otro dominio (fijo en el código, C6): `wp_safe_redirect` lo rechazaría.
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
        \wp_redirect($result);
        exit;
    }
    /** El retorno del Portal con `code` y `state` (o `error=access_denied`). */
    public function handleReturn(): void
    {
        $this->authorize(self::RETURN_ACTION);
        // El nonce ya se comprobó en `authorize()`. Se pasan solo textos: el SDK valida `state` y `code`.
        $query = [];
        foreach (['code', 'state', 'error', 'error_description'] as $name) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce comprobado en authorize().
            $value = isset($_GET[$name]) && is_string($_GET[$name]) ? \sanitize_text_field(\wp_unslash($_GET[$name])) : null;
            if ($value !== null) {
                $query[$name] = $value;
            }
        }
        $this->redirect($this->flow->complete(\get_current_user_id(), $query)->value);
    }
    /** Contingencia: el código que el Portal mostró para copiar. */
    public function handleCode(): void
    {
        $this->authorize(self::CODE_ACTION);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce comprobado en authorize().
        $code = isset($_POST[self::CODE_FIELD]) && is_string($_POST[self::CODE_FIELD]) ? \sanitize_text_field(\wp_unslash($_POST[self::CODE_FIELD])) : '';
        $this->redirect($this->flow->completeWithCode(\get_current_user_id(), $code)->value);
    }
    public function renderNotices(): void
    {
        if (!\current_user_can(self::CAPABILITY)) {
            return;
        }
        if ($this->portal->development) {
            self::printNotice(\LTPPayments\WooCommerce\Connection\ConnectionNotice::ERROR, \LTPPayments\WooCommerce\Connection\ConnectionMessages::developmentMode($this->portal->portalUrl));
        }
        // Solo se lee para mostrar un mensaje fijo de una lista cerrada; no cambia nada, así que no necesita nonce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $result = isset($_GET[self::RESULT_PARAM]) ? \sanitize_key(\wp_unslash((string) $_GET[self::RESULT_PARAM])) : '';
        $message = $result !== '' ? \LTPPayments\WooCommerce\Connection\ConnectionMessages::result($result) : null;
        if ($message !== null) {
            self::printNotice($result === \LTPPayments\WooCommerce\Connection\ConnectResult::Connected->value || $result === 'disconnected' ? 'info' : \LTPPayments\WooCommerce\Connection\ConnectionNotice::ERROR, $message);
        }
        $notice = \LTPPayments\WooCommerce\Connection\ConnectionNotice::forStatus($this->access->status());
        if ($notice !== null) {
            self::printNotice($notice->severity, \LTPPayments\WooCommerce\Connection\ConnectionMessages::notice($notice));
        }
    }
    /** Los minutos que le quedan al «Conectar» pendiente de este administrador, o `null` si no hay. */
    public function pendingMinutesLeft(\LTPPayments\WooCommerce\Connection\Clock $clock): ?int
    {
        return $this->flow->pendingFor(\get_current_user_id())?->minutesLeftAt($clock->now());
    }
    private function addresses(): \LTPPayments\WooCommerce\Connection\StoreAddresses
    {
        $home = \home_url('/');
        return new \LTPPayments\WooCommerce\Connection\StoreAddresses(\LTPPayments\WooCommerce\Connection\StoreAddresses::originOf($home), $home, self::returnUrl(), ($this->webhookUrl)(), \defined('WC_VERSION') && is_string(\constant('WC_VERSION')) ? (string) \constant('WC_VERSION') : 'unknown');
    }
    private static function actionUrl(string $action): string
    {
        return \add_query_arg(['action' => $action, '_wpnonce' => \wp_create_nonce($action)], \admin_url('admin-post.php'));
    }
    private function authorize(string $action): void
    {
        if (!\current_user_can(self::CAPABILITY)) {
            \wp_die(\esc_html__('No tienes permiso para hacer esto.', 'ltp-payments-for-woocommerce'), '', ['response' => 403]);
        }
        \check_admin_referer($action);
    }
    private function redirect(string $result): never
    {
        \wp_safe_redirect(\add_query_arg(self::RESULT_PARAM, $result, ($this->returnPage)()));
        exit;
    }
    private static function printNotice(string $severity, string $message): void
    {
        $class = match ($severity) {
            \LTPPayments\WooCommerce\Connection\ConnectionNotice::ERROR => 'notice-error',
            \LTPPayments\WooCommerce\Connection\ConnectionNotice::WARNING => 'notice-warning',
            default => 'notice-info',
        };
        \printf('<div class="notice %1$s"><p>%2$s</p></div>', \esc_attr($class), \esc_html($message));
    }
}
