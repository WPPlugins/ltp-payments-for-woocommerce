<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Instructions;

use LTPPayments\WooCommerce\Money\Money;
use LTPPayments\WooCommerce\Orders\ChargeRecord;
use LTPPayments\WooCommerce\Orders\ChargeRepository;
use LTPPayments\WooCommerce\Orders\ChargeState;
use LTPPayments\WooCommerce\Orders\Orders;
/**
 * Instrucciones de pago para el cliente (diseño §7/F2-5).
 *
 * En la web (página de gracias y «Mi cuenta → Ver pedido») se incrusta en un iframe la página de pago que arma Core en
 * `payment_url`: es la que diseñó LatinPay y se actualiza sola cuando llega el pago. Core solo deja incrustarla en el
 * sitio de la tienda que creó la deuda. Debajo queda el bloque propio (código, monto, vencimiento y «Copiar código») como
 * respaldo: se ve mientras el iframe no avise que cargó, si no hay `payment_url` o si no hay JavaScript.
 * En el correo no hay iframes: va solo el bloque de texto.
 *  - Página de gracias clásica o con bloque `order-confirmation-additional-information` (`woocommerce_thankyou_ltp_payments`)
 *  - Página de gracias por bloques sin `additional-information` (`render_block` tras `woocommerce/order-confirmation-totals`)
 *  - «Mi cuenta → Ver pedido» (`woocommerce_view_order`)
 *  - Correo de pedido en espera (`woocommerce_email_before_order_table`)
 */
final class Instructions
{
    private const GATEWAY_ID = 'ltp_payments';
    private const CONFIRMATION_FALLBACK_BLOCK = 'woocommerce/order-confirmation-totals';
    private const DEFAULT_GUEST_GRACE_SECONDS = 600;
    private static ?self $instance = null;
    /** @var array<int, true> Pedidos ya impresos en la petición actual para no duplicar entre hooks y bloques. */
    private array $renderedOrders = [];
    public function __construct(private readonly ChargeRepository $charges)
    {
    }
    public static function register(?ChargeRepository $charges = null): self
    {
        $repository = $charges ?? Orders::instance()->repository();
        $instructions = new self($repository);
        $instructions->registerHooks();
        self::$instance = $instructions;
        return $instructions;
    }
    public function registerHooks(): void
    {
        add_action('woocommerce_thankyou_ltp_payments', [$this, 'renderForOrder'], 10, 1);
        // Respaldo para plantillas de bloques de confirmación que omitan `woocommerce/order-confirmation-additional-information`.
        add_filter('render_block', [$this, 'renderBlockContent'], 10, 2);
        add_action('woocommerce_view_order', [$this, 'renderForOrder'], 10, 1);
        add_action('woocommerce_email_before_order_table', [$this, 'renderForEmail'], 10, 4);
    }
    /**
     * @param int|object $orderIdOrOrder
     */
    public function renderForOrder(mixed $orderIdOrOrder): void
    {
        $html = $this->orderInstructionsHtml(self::resolveOrderId($orderIdOrOrder));
        if ($html !== '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML escapado por renderFrameHtml/renderHtml.
            echo $html;
        }
    }
    /**
     * Respaldo en la plantilla de bloques «Order received»: añade las instrucciones tras el bloque de totales solo si el
     * visitante está autorizado a ver ese pedido (mismo criterio que `AbstractOrderConfirmationBlock`) y aún no se imprimieron.
     *
     * @param array<string, mixed> $block
     */
    public function renderBlockContent(string $blockContent, array $block): string
    {
        if (($block['blockName'] ?? null) !== self::CONFIRMATION_FALLBACK_BLOCK) {
            return $blockContent;
        }
        if (!$this->isOrderReceivedEndpoint()) {
            return $blockContent;
        }
        $orderId = function_exists('get_query_var') ? absint(get_query_var('order-received')) : 0;
        if ($orderId <= 0 || isset($this->renderedOrders[$orderId]) || !function_exists('wc_get_order')) {
            return $blockContent;
        }
        $order = wc_get_order($orderId);
        if (!is_object($order)) {
            return $blockContent;
        }
        $providedKey = self::requestedOrderKey();
        $currentUserId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if (!$this->canDisplayInConfirmationBlock($order, $providedKey, $currentUserId, $this->guestContextFromWordPress($order, $orderId))) {
            return $blockContent;
        }
        $instructionsHtml = $this->orderInstructionsHtml($orderId);
        if ($instructionsHtml === '') {
            return $blockContent;
        }
        return $blockContent . $instructionsHtml;
    }
    /**
     * Comprueba si el visitante tiene permiso para ver las instrucciones en la página de confirmación de bloques.
     *
     * @param array{
     *     verify_known_shoppers?: bool,
     *     session_draft_order_id?: int,
     *     now?: int,
     *     grace_seconds?: int,
     *     email_verified_by_post?: bool,
     *     email_verification_required?: bool,
     * } $context
     */
    public function canDisplayInConfirmationBlock(object $order, string $providedKey, int $currentUserId, array $context = []): bool
    {
        $orderId = self::resolveOrderId($order);
        if ($orderId <= 0 || !self::isLatinPayOrder($order) || !self::hasValidOrderKey($order, $providedKey)) {
            return \false;
        }
        $ownerId = self::orderOwnerId($order);
        if ($ownerId > 0) {
            $verifyKnown = $context['verify_known_shoppers'] ?? \true;
            return !$verifyKnown || $ownerId === $currentUserId;
        }
        return $this->isGuestOrderAccessAllowed($order, $orderId, $context);
    }
    private function orderInstructionsHtml(int $orderId): string
    {
        if ($orderId <= 0 || isset($this->renderedOrders[$orderId])) {
            return '';
        }
        $charge = $this->charges->findByOrder($orderId);
        if ($charge === null || $charge->lookupCode === null || $charge->state === ChargeState::Paid) {
            return '';
        }
        $this->renderedOrders[$orderId] = \true;
        self::enqueueCopyScript();
        $frameUrl = self::embeddableUrl($charge->paymentUrl);
        if ($frameUrl !== null) {
            self::enqueueFrameScript();
            return self::renderFrameHtml($frameUrl, self::renderHtml($charge));
        }
        return self::renderHtml($charge);
    }
    private function isOrderReceivedEndpoint(): bool
    {
        if (function_exists('is_order_received_page')) {
            return (bool) is_order_received_page();
        }
        if (function_exists('is_wc_endpoint_url')) {
            return (bool) is_wc_endpoint_url('order-received');
        }
        return \false;
    }
    /** @return array<string, mixed> */
    private function guestContextFromWordPress(object $order, int $orderId): array
    {
        $verifyKnown = function_exists('apply_filters') ? (bool) apply_filters('woocommerce_order_received_verify_known_shoppers', \true) : \true;
        $graceSeconds = function_exists('apply_filters') ? (int) apply_filters('woocommerce_order_email_verification_grace_period', self::DEFAULT_GUEST_GRACE_SECONDS, $order, 'order-received') : self::DEFAULT_GUEST_GRACE_SECONDS;
        $verificationRequired = function_exists('apply_filters') ? (bool) apply_filters('woocommerce_order_email_verification_required', \true, $order, 'order-received') : \true;
        $draftOrderId = 0;
        if (function_exists('WC') && is_object(WC()->session ?? null) && method_exists(WC()->session, 'get')) {
            $draftOrderId = (int) WC()->session->get('store_api_draft_order');
        }
        return ['verify_known_shoppers' => $verifyKnown, 'session_draft_order_id' => $draftOrderId, 'now' => time(), 'grace_seconds' => $graceSeconds, 'email_verified_by_post' => self::isEmailVerifiedByPost($order), 'email_verification_required' => $verificationRequired];
    }
    /** @param array<string, mixed> $context */
    private function isGuestOrderAccessAllowed(object $order, int $orderId, array $context): bool
    {
        if ((int) ($context['session_draft_order_id'] ?? 0) === $orderId) {
            return \true;
        }
        $now = (int) ($context['now'] ?? time());
        $graceSeconds = max(0, (int) ($context['grace_seconds'] ?? self::DEFAULT_GUEST_GRACE_SECONDS));
        $created = method_exists($order, 'get_date_created') ? $order->get_date_created() : null;
        if ($created instanceof \DateTimeInterface) {
            $age = $now - $created->getTimestamp();
            if ($age >= 0 && $age <= $graceSeconds) {
                return \true;
            }
        }
        if (($context['email_verified_by_post'] ?? \false) === \true) {
            return \true;
        }
        return ($context['email_verification_required'] ?? \true) === \false;
    }
    private static function isLatinPayOrder(object $order): bool
    {
        return method_exists($order, 'get_payment_method') && $order->get_payment_method() === self::GATEWAY_ID;
    }
    private static function orderOwnerId(object $order): int
    {
        if (method_exists($order, 'get_user_id')) {
            return (int) $order->get_user_id();
        }
        if (method_exists($order, 'get_customer_id')) {
            return (int) $order->get_customer_id();
        }
        return 0;
    }
    private static function hasValidOrderKey(object $order, string $providedKey): bool
    {
        if ($providedKey === '') {
            return \false;
        }
        if (method_exists($order, 'key_is_valid')) {
            return (bool) $order->key_is_valid($providedKey);
        }
        if (method_exists($order, 'get_order_key')) {
            $expected = (string) $order->get_order_key();
            return $expected !== '' && hash_equals($expected, $providedKey);
        }
        return \false;
    }
    private static function requestedOrderKey(): string
    {
        // La llave del pedido (?key=) autentica esta URL vía key_is_valid(): no lleva nonce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
    }
    private static function isEmailVerifiedByPost(object $order): bool
    {
        if (!function_exists('wp_verify_nonce') || !method_exists($order, 'get_billing_email')) {
            return \false;
        }
        $billingEmail = strtolower(trim((string) $order->get_billing_email()));
        if ($billingEmail === '') {
            return \false;
        }
        $nonce = isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, 'wc_verify_email') && !wp_verify_nonce($nonce, 'wc_create_account')) {
            return \false;
        }
        $submitted = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim(sanitize_text_field(wp_unslash($_POST['email'])))) : '';
        return $submitted !== '' && hash_equals($billingEmail, $submitted);
    }
    public const COPY_SCRIPT_HANDLE = 'ltp-payments-copy-code';
    public const FRAME_SCRIPT_HANDLE = 'ltp-payments-payment-frame';
    /** El script que ajusta la altura del iframe y cambia el respaldo por la página de Core cuando esta avisa. */
    public static function enqueueFrameScript(): void
    {
        if (!function_exists('wp_enqueue_script') || !function_exists('plugins_url')) {
            return;
        }
        wp_enqueue_script(self::FRAME_SCRIPT_HANDLE, plugins_url('assets/js/payment-frame.js', dirname(__DIR__, 2) . '/ltp-payments-for-woocommerce.php'), [], '0.2.0', \true);
    }
    /**
     * La `payment_url` de Core si se puede incrustar: https, o http solo en esta máquina (stack local de desarrollo).
     * Cualquier otra cosa (vacía, otro esquema, credenciales en la URL) no se incrusta y queda el bloque propio.
     */
    public static function embeddableUrl(?string $paymentUrl): ?string
    {
        if ($paymentUrl === null || $paymentUrl === '') {
            return null;
        }
        $parts = \wp_parse_url($paymentUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $local = $host === 'localhost' || $host === '127.0.0.1' || str_ends_with($host, '.localhost');
        if ($scheme !== 'https' && !($scheme === 'http' && $local)) {
            return null;
        }
        return $paymentUrl;
    }
    /**
     * El iframe con la página de pago de Core, como una tarjeta de borde fino y suave (1px, 12px de radio, sin sombra:
     * el radio recorta el contenido del iframe), y debajo el bloque propio como respaldo. El iframe empieza oculto (pero
     * con el ancho real, para que Core elija bien su diseño) y `assets/js/payment-frame.js` lo muestra cuando la página
     * avisa su altura por `postMessage`.
     */
    public static function renderFrameHtml(string $paymentUrl, string $fallbackHtml): string
    {
        $html = '<section class="ltp-payments-payment" data-ltp-payments-frame="1" style="position:relative; margin:20px 0;">';
        $html .= '<iframe class="ltp-payments-payment-frame" src="' . esc_url($paymentUrl) . '"' . ' title="' . esc_attr__('Paga tu pedido con LatinPay', 'ltp-payments-for-woocommerce') . '"' . ' referrerpolicy="no-referrer" allow="clipboard-write" aria-hidden="true" tabindex="-1"' . ' style="position:absolute; top:0; left:0; box-sizing:border-box; width:100%; height:640px; display:block; visibility:hidden;' . ' border:1px solid #d6e2ed; border-radius:12px; background:#fff;"></iframe>';
        $html .= '<div class="ltp-payments-payment-fallback">' . $fallbackHtml . '</div>';
        $html .= '</section>';
        return $html;
    }
    /** El script del botón «Copiar código» (en el pie: se puede pedir mientras se imprime la página). */
    public static function enqueueCopyScript(): void
    {
        if (!function_exists('wp_enqueue_script') || !function_exists('plugins_url')) {
            return;
        }
        wp_enqueue_script(self::COPY_SCRIPT_HANDLE, plugins_url('assets/js/copy-code.js', dirname(__DIR__, 2) . '/ltp-payments-for-woocommerce.php'), [], '0.1.0', \true);
    }
    /**
     * @param object $order
     * @param bool $sentToAdmin
     * @param bool $plainText
     * @param object|null $email
     */
    public function renderForEmail(object $order, bool $sentToAdmin, bool $plainText, ?object $email = null): void
    {
        if ($sentToAdmin) {
            return;
        }
        $orderId = self::resolveOrderId($order);
        if ($orderId <= 0) {
            return;
        }
        $charge = $this->charges->findByOrder($orderId);
        if ($charge === null || $charge->lookupCode === null || $charge->state === ChargeState::Paid) {
            return;
        }
        if ($plainText) {
            echo "\n" . esc_html__('INSTRUCCIONES DE PAGO LATINPAY', 'ltp-payments-for-woocommerce') . "\n";
            echo esc_html__('Código de pago: ', 'ltp-payments-for-woocommerce') . esc_html((string) $charge->lookupCode) . "\n";
            echo esc_html__('Monto a pagar: ', 'ltp-payments-for-woocommerce') . esc_html($charge->amount->toText() . ' ' . $charge->amount->currency()) . "\n";
            echo esc_html__('Vence el: ', 'ltp-payments-for-woocommerce') . esc_html($charge->expiresAt->format('d/m/Y H:i')) . " UTC\n\n";
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderEmailHtml() escapa cada valor (esc_html/esc_url).
        echo self::renderEmailHtml($charge);
    }
    /**
     * Renderiza el bloque visual en la web con botón de copiar (vanilla JS).
     */
    public static function renderHtml(ChargeRecord $charge): string
    {
        $code = esc_html($charge->lookupCode ?? '');
        $amount = esc_html($charge->amount->toText() . ' ' . $charge->amount->currency());
        $expires = esc_html($charge->expiresAt->format('d/m/Y H:i'));
        $paymentUrl = $charge->paymentUrl;
        $html = '<section class="ltp-payments-payment-instructions" style="background:#f7f9fa; border:1px solid #dcdfe6; border-radius:8px; padding:20px; margin:20px 0;">';
        $html .= '<h2 style="margin-top:0; color:#1a1a1a;">' . esc_html__('Instrucciones para pagar tu pedido con LatinPay', 'ltp-payments-for-woocommerce') . '</h2>';
        $html .= '<p>' . esc_html__('Tu código de pago ha sido generado. Puedes pagar a través de tu banca por internet, banca móvil o agentes autorizados.', 'ltp-payments-for-woocommerce') . '</p>';
        $html .= '<div style="background:#fff; border:2px dashed #0073aa; border-radius:6px; padding:15px; text-align:center; margin:15px 0;">';
        $html .= '<span style="display:block; font-size:0.9em; color:#666; text-transform:uppercase; letter-spacing:1px;">' . esc_html__('Código de pago CIP / LatinPay', 'ltp-payments-for-woocommerce') . '</span>';
        $html .= '<span id="ltp-payments-cip-code" style="display:block; font-size:2em; font-weight:bold; letter-spacing:2px; color:#0073aa; margin:10px 0;">' . $code . '</span>';
        // El código va en un atributo `data-code` (escapado para atributo) y lo lee `assets/js/copy-code.js`: nunca se
        // interpola en JavaScript.
        $html .= '<button type="button" class="button ltp-payments-copy-code" data-ltp-payments-copy="1" data-code="' . esc_attr($charge->lookupCode ?? '') . '"' . ' data-copied="' . esc_attr__('Código copiado al portapapeles.', 'ltp-payments-for-woocommerce') . '" style="cursor:pointer;">' . esc_html__('Copiar código', 'ltp-payments-for-woocommerce') . '</button>';
        $html .= '</div>';
        $html .= '<ul style="margin:15px 0; padding-left:20px; line-height:1.6;">';
        $html .= '<li><strong>' . esc_html__('Monto exacto a pagar:', 'ltp-payments-for-woocommerce') . '</strong> ' . $amount . '</li>';
        $html .= '<li><strong>' . esc_html__('Pagar antes de:', 'ltp-payments-for-woocommerce') . '</strong> ' . $expires . ' UTC</li>';
        $html .= '<li><strong>' . esc_html__('Dónde pagar:', 'ltp-payments-for-woocommerce') . '</strong> ' . esc_html__('En la sección «Pago de Servicios» o «Recaudación» de tu banco (BCP, BBVA, Interbank, Scotiabank, BanBif, etc.) buscando LatinPay o PagoEfectivo.', 'ltp-payments-for-woocommerce') . '</li>';
        $html .= '</ul>';
        if ($paymentUrl !== null && $paymentUrl !== '') {
            $html .= '<p style="margin-top:15px;"><a href="' . esc_url($paymentUrl) . '" target="_blank" rel="noopener noreferrer" class="button button-primary" style="display:inline-block; padding:10px 18px; text-decoration:none;">' . esc_html__('Abrir la página de pago', 'ltp-payments-for-woocommerce') . '</a></p>';
        }
        $html .= '</section>';
        return $html;
    }
    public static function renderEmailHtml(ChargeRecord $charge): string
    {
        $code = esc_html($charge->lookupCode ?? '');
        $amount = esc_html($charge->amount->toText() . ' ' . $charge->amount->currency());
        $expires = esc_html($charge->expiresAt->format('d/m/Y H:i'));
        $html = '<div style="background:#f7f9fa; border:1px solid #e5e5e5; padding:15px; margin:20px 0; border-radius:6px;">';
        $html .= '<h3 style="margin-top:0;">' . esc_html__('Código de pago LatinPay', 'ltp-payments-for-woocommerce') . '</h3>';
        $html .= '<p><strong>' . esc_html__('Código:', 'ltp-payments-for-woocommerce') . '</strong> <span style="font-size:1.3em; font-weight:bold; color:#0073aa;">' . $code . '</span></p>';
        $html .= '<p><strong>' . esc_html__('Monto exacto:', 'ltp-payments-for-woocommerce') . '</strong> ' . $amount . '<br>';
        $html .= '<strong>' . esc_html__('Vence el:', 'ltp-payments-for-woocommerce') . '</strong> ' . $expires . ' UTC</p>';
        $html .= '<p style="font-size:0.9em; color:#555;">' . esc_html__('Paga en tu banca por internet, app móvil o agentes autorizados buscando el servicio LatinPay con tu código.', 'ltp-payments-for-woocommerce') . '</p>';
        $html .= '</div>';
        return $html;
    }
    private static function resolveOrderId(mixed $orderIdOrOrder): int
    {
        if (is_int($orderIdOrOrder)) {
            return $orderIdOrOrder;
        }
        if (is_numeric($orderIdOrOrder)) {
            return (int) $orderIdOrOrder;
        }
        if (is_object($orderIdOrOrder) && method_exists($orderIdOrOrder, 'get_id')) {
            return (int) $orderIdOrOrder->get_id();
        }
        return 0;
    }
}
