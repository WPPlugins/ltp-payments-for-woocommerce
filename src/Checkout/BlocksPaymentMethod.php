<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use LTPPayments\WooCommerce\Connection\PayerDocumentPolicy;
use LTPPayments\WooCommerce\Money\Money;
use LTPPayments\WooCommerce\Orders\PayerDocument;
/**
 * Integración con el Checkout por Bloques de WooCommerce (diseño §2, §7.1, F4).
 * Registra el método ante `woocommerce_blocks_payment_method_type_registration`
 * y valida los datos del pagador en la Store API del bloque de checkout.
 */
final class BlocksPaymentMethod extends AbstractPaymentMethodType
{
    /** @var string */
    protected $name = \LTPPayments\WooCommerce\Checkout\Gateway::ID;
    private ?\LTPPayments\WooCommerce\Checkout\Gateway $gateway = null;
    public function __construct(private readonly ?\LTPPayments\WooCommerce\Checkout\Gateway $injectedGateway = null, private readonly ?string $pluginUrl = null, private readonly ?PayerDocumentPolicy $policy = null)
    {
    }
    public static function register(): void
    {
        $registerType = static function (): void {
            if (!class_exists(AbstractPaymentMethodType::class)) {
                return;
            }
            add_action('woocommerce_blocks_payment_method_type_registration', static function (mixed $registry): void {
                if (is_object($registry) && method_exists($registry, 'register')) {
                    $registry->register(new self());
                }
            });
        };
        // El plugin arranca en plugins_loaded (prioridad 11): con WooCommerce reciente «woocommerce_blocks_loaded» ya se
        // disparó a esa altura y un add_action tardío nunca correría (el método no aparecía en el checkout por bloques).
        if (function_exists('did_action') && did_action('woocommerce_blocks_loaded') > 0) {
            $registerType();
        } else {
            add_action('woocommerce_blocks_loaded', $registerType);
        }
        // Validación en la Store API para checkout por bloques (FL10)
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'handleStoreApiCheckout'], 10, 2);
    }
    public function initialize(): void
    {
        $this->settings = get_option('woocommerce_' . $this->name . '_settings', []);
        $url = $this->pluginUrl ?? (function_exists('plugins_url') ? plugins_url('', dirname(__DIR__, 2) . '/ltp-payments-for-woocommerce.php') : '');
        $scriptUrl = rtrim($url, '/') . '/assets/js/blocks.js';
        $scriptAsset = ['dependencies' => ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n'], 'version' => \LTPPayments\WooCommerce\Checkout\CheckoutAssets::VERSION];
        if (function_exists('wp_register_script')) {
            wp_register_script('ltp-payments-blocks', $scriptUrl, $scriptAsset['dependencies'], $scriptAsset['version'], \true);
        }
    }
    public function is_active(): bool
    {
        return $this->getGateway()->is_available();
    }
    /**
     * @return list<string>
     */
    public function get_payment_method_script_handles(): array
    {
        return ['ltp-payments-blocks'];
    }
    /**
     * @return array<string, mixed>
     */
    public function get_payment_method_data(): array
    {
        $gateway = $this->getGateway();
        $policy = $this->policy ?? PayerDocument::policy();
        return ['title' => $gateway->get_option('title', 'LatinPay'), 'description' => $gateway->get_option('description', 'Paga con un código desde la app móvil, la banca por internet o el cajero de cualquier banco.'), 'supports' => ['products'], 'is_available' => $gateway->is_available(), 'logo_url' => \LTPPayments\WooCommerce\Checkout\CheckoutAssets::logoUrl(), 'document_policy' => ['mode' => $policy->mode()->value, 'limits' => $policy->limits()]];
    }
    private function getGateway(): \LTPPayments\WooCommerce\Checkout\Gateway
    {
        if ($this->injectedGateway !== null) {
            return $this->injectedGateway;
        }
        if ($this->gateway === null) {
            $gateways = function_exists('WC') && WC()->payment_gateways !== null ? WC()->payment_gateways->payment_gateways() : [];
            $this->gateway = $gateways[$this->name] ?? new \LTPPayments\WooCommerce\Checkout\Gateway();
        }
        return $this->gateway;
    }
    /**
     * Valida y procesa los datos del pagador en la Store API (bloques).
     *
     * @param object $order Instancia de WC_Order.
     * @param object $request Instancia de WP_REST_Request.
     */
    public static function handleStoreApiCheckout(object $order, object $request, ?PayerDocumentPolicy $policy = null): void
    {
        $paymentMethod = method_exists($request, 'get_param') ? $request->get_param('payment_method') : null;
        if ($paymentMethod !== \LTPPayments\WooCommerce\Checkout\Gateway::ID) {
            return;
        }
        $paymentData = method_exists($request, 'get_param') ? (array) $request->get_param('payment_data') : [];
        $docType = null;
        $docNumber = null;
        foreach ($paymentData as $item) {
            if (is_array($item)) {
                $key = $item['key'] ?? null;
                $val = $item['value'] ?? null;
                if ($key === 'ltp_payments_document_type') {
                    $docType = $val;
                } elseif ($key === 'ltp_payments_document_number') {
                    $docNumber = $val;
                }
            }
        }
        // Si viene asociativo directo
        if ($docType === null && isset($paymentData['ltp_payments_document_type'])) {
            $docType = $paymentData['ltp_payments_document_type'];
        }
        if ($docNumber === null && isset($paymentData['ltp_payments_document_number'])) {
            $docNumber = $paymentData['ltp_payments_document_number'];
        }
        // Mismo criterio e importe (currency + amount) que se envía al cobro.
        $currency = method_exists($order, 'get_currency') ? (string) $order->get_currency() : 'PEN';
        $totalRaw = method_exists($order, 'get_total') ? $order->get_total() : '0.00';
        try {
            $orderTotal = Money::fromWooCommerceTotal($totalRaw, $currency);
        } catch (\Throwable) {
            $orderTotal = null;
        }
        $result = PayerDocument::resolve($docType, $docNumber, $orderTotal, $policy);
        if (!$result->valid) {
            if (class_exists('\Automattic\WooCommerce\StoreApi\Exceptions\RouteException')) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('ltp_payments_invalid_document', $result->message, 400);
            }
            throw new \InvalidArgumentException($result->message);
        }
        // Solo se registra si el comprador ingresó documento (cuando no es requerido y está vacío, no se guarda meta).
        if ($result->document !== null) {
            PayerDocument::remember($order, $result->document['type'], $result->document['number']);
        }
    }
}
