<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use LTPPayments\WooCommerce\Connection\ChargePayer;
use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Connection\Connection;
use LTPPayments\WooCommerce\Connection\LatinPayAccess;
use LTPPayments\WooCommerce\Connection\PayerDocumentMode;
use LTPPayments\WooCommerce\Connection\PayerDocumentPolicy;
use LTPPayments\WooCommerce\Connection\Outcome\Created;
use LTPPayments\WooCommerce\Connection\Outcome\LimitExceeded;
use LTPPayments\WooCommerce\Connection\Outcome\NeedsReconnect;
use LTPPayments\WooCommerce\Connection\Outcome\RateLimited;
use LTPPayments\WooCommerce\Connection\Outcome\Rejected;
use LTPPayments\WooCommerce\Connection\Outcome\Unavailable;
use LTPPayments\WooCommerce\Connection\Outcome\Uncertain;
use LTPPayments\WooCommerce\Connection\SupportedCurrencies;
use LTPPayments\WooCommerce\Environment\Environment;
use LTPPayments\WooCommerce\Money\Money;
use LTPPayments\WooCommerce\Orders\AlertKind;
use LTPPayments\WooCommerce\Orders\AlertLog;
use LTPPayments\WooCommerce\Orders\ChargeDraft;
use LTPPayments\WooCommerce\Orders\ChargeRepository;
use LTPPayments\WooCommerce\Orders\ChargeState;
use LTPPayments\WooCommerce\Orders\OrderStatus;
use LTPPayments\WooCommerce\Orders\Orders;
use LTPPayments\WooCommerce\Orders\PayerDocument;
use LTPPayments\WooCommerce\Orders\OrderScheduler;
/**
 * Pasarela de pago de WooCommerce para LatinPay (diseño §7.1, §7.7, F2-4).
 * ID: `ltp_payments`. Soporta productos físicos y virtuales (`supports = ['products']`), sin reembolsos automáticos (D-6).
 */
class Gateway extends \WC_Payment_Gateway
{
    public const ID = 'ltp_payments';
    /** Cuántas veces seguidas se pide un cobro nuevo si Core devuelve uno con el borrado ya programado (D3): un tope, no un bucle. */
    private const MAX_REPLACEMENTS = 3;
    private readonly LatinPayAccess $access;
    private readonly ChargeRepository $charges;
    private readonly AlertLog $alerts;
    private readonly OrderScheduler $scheduler;
    private readonly Clock $clock;
    private readonly ?PayerDocumentPolicy $policy;
    private readonly \LTPPayments\WooCommerce\Checkout\ChargeFingerprint $fingerprints;
    /** @var array<string, mixed> */
    private array $formFieldsDefinition;
    /**
     * Los campos de ajustes, o quien los construye. Se construyen al crear la pasarela (después de `init`), nunca en
     * `plugins_loaded`: llevan textos traducibles y WordPress avisa si se cargan las traducciones antes de tiempo.
     *
     * @var array<string, mixed>|(\Closure(): array<string, mixed>)
     */
    private static array|\Closure $sharedFormFields = [];
    /** @var (\Closure(): string)|null */
    private static ?\Closure $connectionBlockRenderer = null;
    /** @param array<string, mixed>|(\Closure(): array<string, mixed>) $fields */
    public static function setFormFields(array|\Closure $fields): void
    {
        self::$sharedFormFields = $fields;
    }
    public static function setConnectionBlockRenderer(?\Closure $renderer): void
    {
        self::$connectionBlockRenderer = $renderer;
    }
    /**
     * Registra el método de pago en WooCommerce y guarda los campos de ajustes.
     *
     * @param array<string, mixed>|(\Closure(): array<string, mixed>) $formFields
     * @param (\Closure(): string)|null $connectionBlockRenderer
     */
    public static function register(array|\Closure $formFields = [], ?\Closure $connectionBlockRenderer = null): void
    {
        self::setFormFields($formFields);
        self::setConnectionBlockRenderer($connectionBlockRenderer);
        add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
            $gateways[] = self::class;
            return $gateways;
        });
        \LTPPayments\WooCommerce\Checkout\BlocksPaymentMethod::register();
        \LTPPayments\WooCommerce\Checkout\CheckoutAssets::register();
    }
    /**
     * @param array<string, mixed> $formFields
     */
    public function __construct(?LatinPayAccess $access = null, ?ChargeRepository $charges = null, ?AlertLog $alerts = null, ?OrderScheduler $scheduler = null, ?Clock $clock = null, array $formFields = [], ?PayerDocumentPolicy $policy = null, ?\LTPPayments\WooCommerce\Checkout\ChargeFingerprint $fingerprints = null)
    {
        $this->id = self::ID;
        $this->has_fields = \true;
        $this->method_title = 'LTP Payments';
        $this->icon = \LTPPayments\WooCommerce\Checkout\CheckoutAssets::logoUrl();
        $this->method_description = __('Acepta pagos en soles y dólares mediante códigos de pago bancarios emitidos con LatinPay.', 'ltp-payments-for-woocommerce');
        $this->supports = ['products'];
        $this->formFieldsDefinition = $formFields;
        if ($access !== null) {
            $this->access = $access;
        } elseif (class_exists(Connection::class)) {
            $this->access = Connection::access();
        }
        if ($charges !== null && $alerts !== null && $scheduler !== null) {
            $this->charges = $charges;
            $this->alerts = $alerts;
            $this->scheduler = $scheduler;
        } elseif (class_exists(Orders::class)) {
            $orders = Orders::instance();
            $this->charges = $charges ?? $orders->repository();
            $this->alerts = $alerts ?? $orders->alerts();
            $this->scheduler = $scheduler ?? $orders->scheduler();
        }
        $this->clock = $clock ?? new \LTPPayments\WooCommerce\Checkout\SystemClock();
        $this->policy = $policy;
        $this->fingerprints = $fingerprints ?? \LTPPayments\WooCommerce\Checkout\ChargeFingerprint::forWordPress();
        $this->init_form_fields();
        $this->init_settings();
        $this->title = (string) $this->get_option('title', 'Pago con código bancario (LatinPay)');
        $this->description = (string) $this->get_option('description', 'Paga desde tu banca móvil, por internet o en agentes con el código emitido al finalizar el pedido.');
        $this->enabled = (string) $this->get_option('enabled', 'yes');
    }
    public function init_form_fields(): void
    {
        if ($this->formFieldsDefinition !== []) {
            $this->form_fields = $this->formFieldsDefinition;
            return;
        }
        if (self::$sharedFormFields instanceof \Closure) {
            self::$sharedFormFields = (self::$sharedFormFields)();
        }
        if (self::$sharedFormFields !== []) {
            $this->form_fields = self::$sharedFormFields;
            return;
        }
        $this->form_fields = ['enabled' => ['title' => __('Activar / Desactivar', 'ltp-payments-for-woocommerce'), 'label' => __('Activar pasarela de pago LatinPay', 'ltp-payments-for-woocommerce'), 'type' => 'checkbox', 'default' => 'yes'], 'title' => ['title' => __('Título', 'ltp-payments-for-woocommerce'), 'type' => 'text', 'description' => __('Título que ve el cliente en el checkout.', 'ltp-payments-for-woocommerce'), 'default' => __('Pago con código bancario (LatinPay)', 'ltp-payments-for-woocommerce')], 'description' => ['title' => __('Descripción', 'ltp-payments-for-woocommerce'), 'type' => 'textarea', 'description' => __('Descripción que ve el cliente en el checkout.', 'ltp-payments-for-woocommerce'), 'default' => __('Paga desde tu banca móvil, por internet o en agentes con el código emitido al finalizar el pedido.', 'ltp-payments-for-woocommerce')]];
    }
    /**
     * Dibuja el bloque de conexión en la pantalla de ajustes de WooCommerce.
     *
     * @param string $key
     * @param array<string, mixed> $data
     */
    public function generate_ltp_payments_connection_html(string $key, array $data): string
    {
        return self::$connectionBlockRenderer !== null ? (self::$connectionBlockRenderer)() : '';
    }
    /**
     * Comprueba si el medio de pago está disponible para el carrito o pedido actual (§7.1).
     */
    public function is_available(): bool
    {
        if (!parent::is_available()) {
            return \false;
        }
        // Comprobación de salud del entorno (PHP, extensiones, etc.)
        if (Environment::blocksSelling()) {
            return \false;
        }
        // Comprobación de la conexión con LatinPay
        if (!isset($this->access) || !$this->access->status()->canCharge()) {
            return \false;
        }
        // Comprobación de moneda
        $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'PEN';
        if (!in_array($currency, SupportedCurrencies::codes(), \true)) {
            return \false;
        }
        // Comprobación de monto mínimo (8.00)
        if (function_exists('WC') && WC()->cart !== null && method_exists(WC()->cart, 'get_total')) {
            $totalRaw = WC()->cart->get_total('edit');
            try {
                $totalMoney = Money::fromWooCommerceTotal($totalRaw, $currency);
                if (!$totalMoney->meetsMinimum()) {
                    return \false;
                }
            } catch (\Throwable) {
                return \false;
            }
        }
        return \true;
    }
    /**
     * Renderiza los campos del método en el checkout clásico: documento del pagador (D-7, FL10).
     */
    public function payment_fields(): void
    {
        $policy = $this->policy ?? PayerDocument::policy();
        $defaultType = $policy->mode() === PayerDocumentMode::Required ? 1 : 0;
        $postedType = self::postedField('ltp_payments_document_type');
        $postedNumber = self::postedField('ltp_payments_document_number');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paymentFieldsHtml() escapa cada valor (esc_html/esc_attr/wp_kses_post).
        echo self::paymentFieldsHtml($this->description, is_scalar($postedType) ? (int) $postedType : $defaultType, is_scalar($postedNumber) ? (string) $postedNumber : '', $policy);
    }
    /**
     * Lee un campo del formulario de pago, ya sin escapes de WordPress y sanitizado. Es el ÚNICO punto del plugin que toca
     * `$_POST`.
     *
     * Devuelve `null` si el campo no llegó y `[]` si llegó como lista (alguien manipuló el formulario): `PayerDocument::resolve()`
     * trata cualquier valor que no sea texto como mal formado y lo rechaza.
     *
     * Sin verificación de nonce propia: WooCommerce la hace antes de llamar a `validate_fields()` y `process_payment()`
     * (`WC_Checkout::process_checkout()` con `woocommerce-process-checkout-nonce`; en «pagar pedido»,
     * `WC_Form_Handler::pay_action()` con `woocommerce-pay`). `payment_fields()` solo vuelve a pintar lo ya escrito y no
     * cambia ningún estado.
     */
    private static function postedField(string $key): array|string|null
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verificado por WooCommerce (ver el docblock).
        if (!isset($_POST[$key])) {
            return null;
        }
        if (is_array($_POST[$key])) {
            return [];
        }
        return sanitize_text_field(wp_unslash((string) $_POST[$key]));
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }
    /**
     * Los campos del checkout clásico, con las filas nativas de WooCommerce (`form-row-first` / `form-row-last`) para que
     * se vean como el resto del formulario del tema.
     */
    public static function paymentFieldsHtml(string $description, int $selectedType, string $docNumber, ?PayerDocumentPolicy $policy = null): string
    {
        $policy ??= PayerDocument::policy();
        $mode = $policy->mode();
        $isRequired = $mode === PayerDocumentMode::Required;
        $types = [1 => 'DNI', 6 => 'RUC', 4 => __('Carné de extranjería', 'ltp-payments-for-woocommerce')];
        if (!$isRequired) {
            $types = [0 => __('Selecciona', 'ltp-payments-for-woocommerce')] + $types;
            if (!isset($types[$selectedType])) {
                $selectedType = 0;
            }
        } elseif (!isset($types[$selectedType])) {
            $selectedType = 1;
        }
        $requiredMark = ' <abbr class="required" title="' . esc_attr__('obligatorio', 'ltp-payments-for-woocommerce') . '">*</abbr>';
        $typeLabelSuffix = $isRequired ? $requiredMark : '';
        $numberLabelSuffix = match ($mode) {
            PayerDocumentMode::Required => $requiredMark,
            PayerDocumentMode::Optional => ' <span class="optional">' . esc_html__('(opcional)', 'ltp-payments-for-woocommerce') . '</span>',
            PayerDocumentMode::RequiredAbove => '',
        };
        $rowRequiredClass = $isRequired ? ' validate-required' : '';
        $requiredAttr = $isRequired ? ' required' : '';
        $html = '<div class="lp-wc">';
        if ($description !== '') {
            $html .= '<p class="lp-wc__desc">' . esc_html($description) . '</p>';
        }
        $html .= '<p class="form-row form-row-first' . $rowRequiredClass . '">';
        $html .= '<label for="ltp_payments_document_type">' . esc_html__('Documento', 'ltp-payments-for-woocommerce') . $typeLabelSuffix . '</label>';
        $html .= '<span class="woocommerce-input-wrapper"><select id="ltp_payments_document_type" name="ltp_payments_document_type" class="select">';
        foreach ($types as $value => $label) {
            $optionValue = $value === 0 ? '' : (string) $value;
            $html .= '<option value="' . esc_attr($optionValue) . '"' . ($value === $selectedType ? ' selected' : '') . '>' . esc_html($label) . '</option>';
        }
        $html .= '</select></span></p>';
        $html .= '<p class="form-row form-row-last' . $rowRequiredClass . '">';
        $html .= '<label for="ltp_payments_document_number">' . esc_html__('Número de documento', 'ltp-payments-for-woocommerce') . $numberLabelSuffix . '</label>';
        $html .= '<span class="woocommerce-input-wrapper"><input type="text" id="ltp_payments_document_number" name="ltp_payments_document_number" class="input-text"' . ' value="' . esc_attr($docNumber) . '" maxlength="20" autocomplete="off" spellcheck="false"' . $requiredAttr . ' /></span></p>';
        $html .= '<div class="clear"></div>';
        if ($mode === PayerDocumentMode::RequiredAbove) {
            $hint = self::thresholdMessage($policy);
            if ($hint !== '') {
                $html .= '<p class="lp-wc__hint">' . esc_html($hint) . '</p>';
            }
        }
        $html .= '</div>';
        return $html;
    }
    /**
     * Valida los campos del documento en el checkout clásico.
     */
    public function validate_fields(): bool
    {
        $result = PayerDocument::resolve(self::postedField('ltp_payments_document_type'), self::postedField('ltp_payments_document_number'), $this->checkoutTotal(), $this->policy);
        if (!$result->valid) {
            wc_add_notice($result->message, 'error');
            return \false;
        }
        return \true;
    }
    /**
     * Una dirección del pedido (`billing` o `shipping`) como mapa, para la huella. Vacía si el pedido no la expone.
     *
     * @return array<string, mixed>
     */
    private static function orderAddress(object $order, string $type): array
    {
        if (!method_exists($order, 'get_address')) {
            return [];
        }
        $address = $order->get_address($type);
        return is_array($address) ? $address : [];
    }
    /** ¿El pedido sigue esperando pago? (pendiente o en espera, sin pagar y fuera de la papelera). */
    private static function isWaitingForPayment(object $order): bool
    {
        $status = method_exists($order, 'get_status') ? OrderStatus::fromSlug((string) $order->get_status()) : null;
        if ($status === null || !$status->isWaiting()) {
            return \false;
        }
        return !(method_exists($order, 'is_paid') && $order->is_paid());
    }
    /**
     * El pedido que WooCommerce acaba de crear para este checkout queda redundante cuando se reutiliza el código de otro: se
     * cancela con una nota que dice cuál (decisión del 2026-11-19; no se elimina, para dejar rastro). El stock aún no se redujo.
     */
    private static function cancelRedundantOrder(object $order, object $existingOrder): void
    {
        if (!method_exists($order, 'update_status')) {
            return;
        }
        $existingNumber = method_exists($existingOrder, 'get_order_number') ? (string) $existingOrder->get_order_number() : (string) (method_exists($existingOrder, 'get_id') ? $existingOrder->get_id() : '');
        $order->update_status('cancelled', sprintf(
            /* translators: %s: número del pedido cuyo código de pago se reutiliza. */
            __('LatinPay: Se reutilizó el código de pago del pedido #%s. Este pedido se cancela para no dejarlo pendiente sin cobro.', 'ltp-payments-for-woocommerce'),
            $existingNumber
        ));
    }
    private function checkoutTotal(): ?Money
    {
        if (function_exists('get_query_var')) {
            $payOrderId = (int) get_query_var('order-pay');
            if ($payOrderId > 0 && function_exists('wc_get_order')) {
                $order = wc_get_order($payOrderId);
                if (is_object($order) && method_exists($order, 'get_total')) {
                    $orderCurrency = method_exists($order, 'get_currency') ? (string) $order->get_currency() : 'PEN';
                    try {
                        return Money::fromWooCommerceTotal($order->get_total(), $orderCurrency);
                    } catch (\Throwable) {
                        return null;
                    }
                }
            }
        }
        $currency = function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : 'PEN';
        if (function_exists('WC') && WC()->cart !== null && method_exists(WC()->cart, 'get_total')) {
            try {
                return Money::fromWooCommerceTotal(WC()->cart->get_total('edit'), $currency);
            } catch (\Throwable) {
                return null;
            }
        }
        return null;
    }
    private static function thresholdMessage(PayerDocumentPolicy $policy): string
    {
        $limits = $policy->limits();
        if ($limits === []) {
            return '';
        }
        $storeCurrency = function_exists('get_woocommerce_currency') ? strtoupper((string) get_woocommerce_currency()) : '';
        if ($storeCurrency !== '' && isset($limits[$storeCurrency])) {
            $formatted = self::formatThresholdLimit($storeCurrency, $limits[$storeCurrency]);
        } else {
            $parts = [];
            foreach ($limits as $currency => $amount) {
                $parts[] = self::formatThresholdLimit((string) $currency, (string) $amount);
            }
            $formatted = implode(' / ', $parts);
        }
        return sprintf(
            /* translators: %s: moneda e importe límite. */
            __('obligatorio si tu compra supera %s', 'ltp-payments-for-woocommerce'),
            $formatted
        );
    }
    private static function formatThresholdLimit(string $currency, string $amount): string
    {
        $prefix = match (strtoupper($currency)) {
            'PEN' => 'S/',
            'USD' => 'US$',
            default => strtoupper($currency),
        };
        return $prefix . ' ' . $amount;
    }
    /**
     * Procesa el pago del pedido (§7.1, §7.7).
     *
     * @param int $order_id
     * @return array{result: string, redirect?: string}
     */
    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if ($order === null) {
            wc_add_notice(__('No se encontró el pedido a procesar.', 'ltp-payments-for-woocommerce'), 'error');
            return ['result' => 'failure'];
        }
        $now = $this->clock->now();
        $currency = method_exists($order, 'get_currency') ? (string) $order->get_currency() : 'PEN';
        $orderTotal = Money::fromWooCommerceTotal(method_exists($order, 'get_total') ? $order->get_total() : '0.00', $currency);
        $customerId = method_exists($order, 'get_customer_id') ? (int) $order->get_customer_id() : 0;
        $sessionKey = function_exists('WC') && WC()->session !== null && method_exists(WC()->session, 'get_customer_id') ? (string) WC()->session->get_customer_id() : '';
        $cartHash = function_exists('WC') && WC()->cart !== null && method_exists(WC()->cart, 'get_cart_hash') ? (string) WC()->cart->get_cart_hash() : md5((string) $order_id);
        // 1. Extraer datos del pagador y validar contra la política del documento
        // Del formulario clásico o, en bloques, de lo que guardó la Store API en el pedido. Mismo criterio en los dos.
        $postedType = self::postedField('ltp_payments_document_type');
        $postedNumber = self::postedField('ltp_payments_document_number');
        $hasPostDocument = $postedType !== null || $postedNumber !== null;
        $rawType = $hasPostDocument ? $postedType : (method_exists($order, 'get_meta') ? $order->get_meta(PayerDocument::META_TYPE) : null);
        $rawNumber = $hasPostDocument ? $postedNumber : (method_exists($order, 'get_meta') ? $order->get_meta(PayerDocument::META_NUMBER) : null);
        $docResult = PayerDocument::resolve($rawType, $rawNumber, $orderTotal, $this->policy);
        if (!$docResult->valid) {
            wc_add_notice($docResult->message, 'error');
            return ['result' => 'failure'];
        }
        $docType = $docResult->document['type'] ?? null;
        $docNumber = $docResult->document['number'] ?? null;
        $payerName = method_exists($order, 'get_formatted_billing_full_name') ? trim((string) $order->get_formatted_billing_full_name()) : '';
        if ($payerName === '') {
            $first = method_exists($order, 'get_billing_first_name') ? (string) $order->get_billing_first_name() : '';
            $last = method_exists($order, 'get_billing_last_name') ? (string) $order->get_billing_last_name() : '';
            $payerName = trim($first . ' ' . $last);
        }
        if ($payerName === '') {
            $payerName = 'Cliente #' . $order_id;
        }
        $email = method_exists($order, 'get_billing_email') ? (string) $order->get_billing_email() : null;
        $phone = method_exists($order, 'get_billing_phone') ? (string) $order->get_billing_phone() : null;
        try {
            $payer = new ChargePayer($payerName, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $docType, $docNumber);
        } catch (\InvalidArgumentException $e) {
            wc_add_notice($e->getMessage(), 'error');
            return ['result' => 'failure'];
        }
        // 2. Vigencia y vencimiento (FL7, D-3)
        $validityHours = (int) $this->get_option('validity_hours', 24);
        $schedule = (new \LTPPayments\WooCommerce\Checkout\ExpiryPolicy($this->clock, $validityHours))->schedule();
        // 3. Armar el plan del cobro
        $orderNumber = method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order_id;
        $plan = \LTPPayments\WooCommerce\Checkout\ChargePlan::create((string) $order_id, $orderNumber, $orderTotal, $schedule, $payer);
        // 4. La huella de lo que se mandaría a Core (pagador, monto, moneda) más las direcciones del pedido: con ella se
        // decide la reutilización estricta y se guarda junto al cobro (se borra al confirmar el pago o por retención, FL10).
        $fingerprint = $this->fingerprints->compute($plan->request(), self::orderAddress($order, 'billing'), self::orderAddress($order, 'shipping'));
        // 5. Código reactivo con ChargeReuse (§7.7): reutilización ESTRICTA, solo si el cobro de ahora sería idéntico al guardado
        $openChargeRecord = $this->charges->findOpenFor($customerId, $sessionKey);
        if ($openChargeRecord !== null && $openChargeRecord->orderId !== $order_id) {
            $openCharge = new \LTPPayments\WooCommerce\Checkout\OpenCharge((string) $openChargeRecord->orderId, $openChargeRecord->snapshot(), $openChargeRecord->cartHash, $openChargeRecord->fingerprint);
            $cartSnapshot = new \LTPPayments\WooCommerce\Checkout\CartSnapshot($orderTotal, $cartHash, $fingerprint);
            $reuseDecision = (new \LTPPayments\WooCommerce\Checkout\ChargeReuse())->decide($openCharge, $cartSnapshot, $now);
            if ($reuseDecision->action === \LTPPayments\WooCommerce\Checkout\ReuseAction::Reuse) {
                $existingOrder = wc_get_order((int) $openCharge->orderId);
                // Solo si el pedido viejo SIGUE ESPERANDO pago: `wc_get_order` también devuelve pedidos en la papelera, cancelados
                // o ya pagados, y mandar al cliente ahí lo dejaría sin cobro.
                if (is_object($existingOrder) && self::isWaitingForPayment($existingOrder)) {
                    // El pedido nuevo queda redundante (WooCommerce lo creó antes de llegar aquí): se cancela con una nota, sin reponer
                    // stock porque aún no se redujo.
                    self::cancelRedundantOrder($order, $existingOrder);
                    return ['result' => 'success', 'redirect' => $this->get_return_url($existingOrder)];
                }
                // El pedido viejo ya no espera pago: su código no sirve a este checkout. Se desvincula y se crea uno nuevo.
                $this->charges->markState((int) $openCharge->orderId, ChargeState::Superseded, $now);
            } elseif ($reuseDecision->retirePreviousAs !== null) {
                $this->charges->markState((int) $openCharge->orderId, $reuseDecision->retirePreviousAs, $now);
            }
        }
        // 6. Persistir en ltp_payments_charges ANTES de llamar
        $draft = new ChargeDraft($order_id, $customerId, $sessionKey, $cartHash, (string) $order_id, (string) $order_id, $plan->toJson(), $orderTotal, $schedule->codeExpiresAt, fingerprint: $fingerprint);
        $claim = $this->charges->claim($draft, $now);
        $requestToExecute = $plan->request();
        // Un cuerpo guardado por otro total (el cliente cambió el carrito y WooCommerce reanudó el mismo pedido) no se
        // reenvía: daría un código por el monto anterior. Se descarta la fila sin cobro y se reclama con el plan actual.
        if (!$claim->claimed && $claim->record->receivableId === null && !$claim->record->amount->equals($orderTotal) && $this->charges->discardUncreated($order_id)) {
            $claim = $this->charges->claim($draft, $now);
        }
        // Si ya existía la fila (reintento tras Uncertain), repetir con el mismo cuerpo guardado
        if (!$claim->claimed && $claim->record->requestJson !== null) {
            try {
                $existingPlan = \LTPPayments\WooCommerce\Checkout\ChargePlan::fromJson($claim->record->requestJson);
                $requestToExecute = $existingPlan->request();
            } catch (\Throwable) {
                // Reanuda con el plan actual si falla la lectura
            }
        }
        // 6. Enviar petición a LatinPay
        $outcome = $this->access->createCharge($requestToExecute);
        // D3: un replay puede devolver un cobro que Core ya va a borrar (`pendingDeletionAt`). Ese código no sirve: se cierra el intento
        // local y se pide otro con una clave nueva, en esta misma petición y sin error para el cliente. El cliente siempre debe poder
        // pagar; si salen códigos repetidos, se aceptan.
        $replacements = 0;
        while ($outcome instanceof Created && $outcome->isDoomed()) {
            if ($replacements >= self::MAX_REPLACEMENTS) {
                $outcome = new Unavailable('pending_deletion', $requestToExecute->idempotencyKey);
                break;
            }
            $replacements++;
            $replacementPlan = $plan->replacement($requestToExecute->idempotencyKey);
            $restarted = $this->charges->restart(new ChargeDraft($order_id, $customerId, $sessionKey, $cartHash, (string) $order_id, $replacementPlan->idempotencyKey(), $replacementPlan->toJson(), $orderTotal, $schedule->codeExpiresAt, fingerprint: $fingerprint), $now);
            if (!$restarted) {
                $outcome = new Unavailable('pending_deletion', $requestToExecute->idempotencyKey);
                break;
            }
            $requestToExecute = $replacementPlan->request();
            $outcome = $this->access->createCharge($requestToExecute);
        }
        // 7. Manejo del resultado
        if ($outcome instanceof Created) {
            $this->charges->link($order_id, $outcome->receivableId, $outcome->lookupCode, $outcome->paymentUrl, $now);
            // El cobro ya existe con su cuerpo guardado: el documento del pedido ya no hace falta (FL10).
            PayerDocument::forget($order);
            if (function_exists('do_action')) {
                do_action('ltp_payments_charge_linked', $outcome->receivableId, $order_id);
            }
            $waitingStatus = (string) $this->get_option('waiting_status', 'on-hold');
            if (method_exists($order, 'update_status')) {
                $order->update_status($waitingStatus, sprintf(
                    /* translators: 1: código de pago, 2: fecha y hora de vencimiento. */
                    __('LatinPay: Código de pago generado exitosamente: %1$s (vence el %2$s).', 'ltp-payments-for-woocommerce'),
                    $outcome->lookupCode,
                    $schedule->codeExpiresAt->format('Y-m-d H:i:s')
                ));
            }
            if (function_exists('wc_reduce_stock_levels')) {
                wc_reduce_stock_levels($order_id);
            }
            if (function_exists('WC') && WC()->cart !== null && method_exists(WC()->cart, 'empty_cart')) {
                WC()->cart->empty_cart();
            }
            $this->scheduler->scheduleExpiryCheck($order_id, $schedule->codeExpiresAt);
            return ['result' => 'success', 'redirect' => $this->get_return_url($order)];
        }
        if ($outcome instanceof Uncertain) {
            wc_add_notice(__('No pudimos confirmar la respuesta de LatinPay. Por favor, reintenta la confirmación del pedido.', 'ltp-payments-for-woocommerce'), 'error');
            return ['result' => 'failure'];
        }
        if ($outcome instanceof Rejected) {
            if ($outcome->fields !== []) {
                foreach ($outcome->fields as $field => $messages) {
                    foreach ($messages as $msg) {
                        wc_add_notice(sprintf('%s: %s', $field, $msg), 'error');
                    }
                }
            } else {
                wc_add_notice($outcome->message, 'error');
            }
            // Rechazo definitivo: el siguiente intento arma un cuerpo nuevo en vez de repetir el rechazado.
            $this->charges->discardUncreated($order_id);
            return ['result' => 'failure'];
        }
        if ($outcome instanceof RateLimited) {
            wc_add_notice(__('El servicio de cobros está temporalmente ocupado. Por favor, reintenta en unos instantes.', 'ltp-payments-for-woocommerce'), 'error');
            $this->alerts->raise(AlertKind::CreationRateLimited, $order_id, null, null, ['retry_after' => (string) $outcome->retryAfterSeconds]);
            return ['result' => 'failure'];
        }
        if ($outcome instanceof LimitExceeded) {
            wc_add_notice(__('No se pudo procesar el cobro debido a que supera el cupo asignado a la tienda.', 'ltp-payments-for-woocommerce'), 'error');
            $this->alerts->raise(AlertKind::CreationLimitExceeded, $order_id, null, null, ['reason' => $outcome->reason]);
            $this->charges->discardUncreated($order_id);
            return ['result' => 'failure'];
        }
        if ($outcome instanceof NeedsReconnect) {
            // Core rechazó la credencial: la conexión pasa a «reconectar» y el método deja de ofrecerse (is_available).
            Connection::markNeedsReconnect();
            wc_add_notice(__('El método de pago LatinPay requiere mantenimiento. Por favor, elige otro medio o avisa al administrador.', 'ltp-payments-for-woocommerce'), 'error');
            $this->alerts->raise(AlertKind::CreationNeedsReconnect, $order_id, null, null, ['code' => $outcome->apiCode]);
            $this->charges->discardUncreated($order_id);
            return ['result' => 'failure'];
        }
        if ($outcome instanceof Unavailable) {
            wc_add_notice(__('El servicio LatinPay no está disponible en este momento. Por favor, reintenta más tarde.', 'ltp-payments-for-woocommerce'), 'error');
            $details = [];
            if ($outcome->reason !== '') {
                $details['reason'] = $outcome->reason;
            }
            if ($outcome->httpStatus !== null) {
                $details['http_status'] = (string) $outcome->httpStatus;
            }
            if ($outcome->hasRequestId && $outcome->requestId !== null && $outcome->requestId !== '') {
                $details['x_request_id'] = $outcome->requestId;
            }
            $this->alerts->raise(AlertKind::CreationUnavailable, $order_id, null, null, $details);
            return ['result' => 'failure'];
        }
        wc_add_notice(__('Ocurrió un error inesperado al procesar el cobro con LatinPay.', 'ltp-payments-for-woocommerce'), 'error');
        return ['result' => 'failure'];
    }
}
