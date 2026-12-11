<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * La entrada pública de `Environment` (diseño §9.1-E): reúne los hechos reales del servidor, ejecuta
 * {@see EnvironmentCheck} y los muestra.
 *
 *  - **Avisos de administrador** (`admin_notices`): `notice notice-error|notice-warning`, solo para `manage_woocommerce`,
 *    nunca en la tienda ni en los registros. Los descartables llevan `is-dismissible` y, al pulsar la «X», se guarda por usuario
 *    y por AVISO (con nonce) que se descartó: descartar uno no oculta otro.
 *  - Un **bloque persistente** para la página de ajustes ({@see self::renderPersistentBlock()}).
 *  - Una **prueba de Salud del sitio** (`site_status_tests`).
 *
 * Esta carpeta no depende de ninguna otra (§3). Los textos están en español de origen y se traducen con `__()`.
 */
final class Environment
{
    public const CAPABILITY = 'manage_woocommerce';
    public const DISMISS_ACTION = 'ltp_payments_dismiss_notice';
    public const SCRIPT_HANDLE = 'ltp-payments-dismiss-notice';
    private static ?self $instance = null;
    /** @param \Closure(): EnvironmentFacts $facts */
    public function __construct(private readonly string $mainFile, private readonly string $version, private readonly \Closure $facts, private readonly \LTPPayments\WooCommerce\Environment\EnvironmentCheck $check = new \LTPPayments\WooCommerce\Environment\EnvironmentCheck(), private readonly \LTPPayments\WooCommerce\Environment\DismissalPolicy $policy = new \LTPPayments\WooCommerce\Environment\DismissalPolicy(), private readonly \LTPPayments\WooCommerce\Environment\DismissalStore $dismissals = new \LTPPayments\WooCommerce\Environment\UserMetaDismissals())
    {
    }
    /**
     * Registra los avisos, el descarte y la prueba de Salud del sitio. Se llama una vez, desde `Plugin::boot()`.
     *
     * @param string $mainFile La ruta del archivo principal (para localizar el script de los avisos).
     * @param string $version La versión del plugin (para el script).
     * @param (\Closure(): EnvironmentFacts)|null $facts
     */
    public static function register(string $mainFile, string $version, ?\Closure $facts = null): void
    {
        self::$instance = new self($mainFile, $version, $facts ?? static fn(): \LTPPayments\WooCommerce\Environment\EnvironmentFacts => \LTPPayments\WooCommerce\Environment\WordPressFacts::collect());
        \add_action('admin_notices', [self::$instance, 'renderNotices']);
        \add_action('admin_post_' . self::DISMISS_ACTION, [self::$instance, 'handleDismiss']);
        \add_filter('site_status_tests', [self::$instance, 'addSiteHealthTest']);
        \add_action('admin_init', [self::class, 'addPrivacyPolicyContent']);
    }
    public static function addPrivacyPolicyContent(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        wp_add_privacy_policy_content('LTP Payments for WooCommerce', wp_kses_post(wpautop(self::privacyPolicyContent())));
    }
    /**
     * El texto que el plugin aporta a la guía de política de privacidad de WordPress. Debe decir lo mismo que el bloque
     * «External Services» del readme.txt y no contradecir {@see \LTPPayments\WooCommerce\Orders\PrivacyData}.
     */
    public static function privacyPolicyContent(): string
    {
        $site = 'https://latinpay.pe';
        $intro = sprintf(
            /* translators: %s: dirección de LatinPay. */
            __('Al pagar con LatinPay, esta tienda comparte datos personales del comprador con LatinPay (%s), que emite el código de pago bancario y valida la transacción. El plugin no envía datos a ningún otro tercero.', 'ltp-payments-for-woocommerce'),
            $site
        );
        $connection = sprintf(
            /* translators: 1: dirección del Portal de LatinPay. 2: dirección de la API de LatinPay. */
            __('Portal de LatinPay (%1$s) y su API (%2$s): solo para conectar la tienda con la cuenta del comercio. Lo hace un administrador y no se envían datos del comprador.', 'ltp-payments-for-woocommerce'),
            'panel.latinpay.pe',
            'api.latinpay.pe'
        );
        $charge = sprintf(
            /* translators: %s: dirección habitual de la API de cobros de LatinPay. */
            __('API de cobros de LatinPay (su dirección la fija LatinPay al conectar la tienda; normalmente %s): cuando el comprador elige LatinPay y confirma el pedido se crea el cobro. Se envían el importe, la moneda, la descripción (con el número de pedido), la referencia interna del pedido y las fechas de vencimiento; y del comprador, su nombre y, si los proporciona, su correo electrónico, teléfono, tipo de documento (DNI, RUC o CE) y número de documento.', 'ltp-payments-for-woocommerce'),
            'core.latinpay.pe'
        );
        $page = __('Página de pago de LatinPay: se muestra incrustada (en un iframe) en la página de agradecimiento y en «Ver pedido». Al cargarla, LatinPay recibe los datos habituales de una visita web, como la dirección IP y el navegador del comprador.', 'ltp-payments-for-woocommerce');
        $webhook = __('LatinPay avisa a la tienda del resultado del pago mediante un webhook firmado: la tienda no consulta periódicamente el estado de los pagos. Solo cuando hace falta verificar un aviso, la tienda pide a LatinPay sus llaves públicas de firma, sin enviar datos del comprador ni del pedido.', 'ltp-payments-for-woocommerce');
        $stored = __('Qué se guarda en esta tienda: el tipo y el número de documento del pagador, en el pedido; en tablas propias, los cobros (importes, estados, código de pago y el cuerpo enviado a LatinPay, que incluye los datos del pagador y se borra al confirmarse el pago o por retención, a los 14 días), los pagos recibidos, los eventos y las alertas; y las credenciales de conexión con LatinPay, cifradas. Los datos del pagador se incluyen en las herramientas de exportación y borrado de datos personales de WordPress.', 'ltp-payments-for-woocommerce');
        $links = sprintf(
            /* translators: 1: enlace a los términos de servicio de LatinPay. 2: enlace a la política de privacidad de LatinPay. */
            __('Términos de servicio de LatinPay: %1$s. Política de privacidad de LatinPay: %2$s.', 'ltp-payments-for-woocommerce'),
            '<a href="' . esc_url($site . '/tyc') . '">' . $site . '/tyc</a>',
            '<a href="' . esc_url($site . '/politicas') . '">' . $site . '/politicas</a>'
        );
        return $intro . "\n\n" . '<ul><li>' . $connection . '</li><li>' . $charge . '</li><li>' . $page . '</li></ul>' . "\n\n" . $webhook . "\n\n" . $stored . "\n\n" . $links;
    }
    /**
     * Todos los hallazgos de este servidor ahora, ya descartados o no (para el bloque persistente y para decidir).
     *
     * @return list<Finding>
     */
    public static function findings(): array
    {
        return self::instance()->currentFindings();
    }
    /** Desinstalar con borrado de datos: olvida los avisos que descartó cada usuario. */
    public static function deleteUserData(): void
    {
        \LTPPayments\WooCommerce\Environment\UserMetaDismissals::deleteAll();
    }
    /** ¿Algún hallazgo impide cobrar? (PHP, WordPress o WooCommerce por debajo del piso.) */
    public static function blocksSelling(): bool
    {
        return \LTPPayments\WooCommerce\Environment\EnvironmentCheck::blocks(self::findings());
    }
    /** Imprime el bloque persistente (no descartable) para la página de ajustes de LatinPay. Ya va escapado. */
    public static function renderPersistentBlock(): void
    {
        $self = self::instance();
        $items = [];
        foreach ($self->currentFindings() as $finding) {
            $items[] = ['severity' => $finding->severity, 'text' => \LTPPayments\WooCommerce\Environment\FindingMessages::text($finding, $self->dateFormatter())];
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- NoticeView escapa todo lo que imprime.
        echo \LTPPayments\WooCommerce\Environment\NoticeView::persistentBlock($items);
    }
    /** @return list<Finding> */
    public function currentFindings(): array
    {
        return $this->check->run(($this->facts)());
    }
    /**
     * Los avisos que debe ver este usuario ahora (los descartados siguen ocultos hasta que pasan sus días).
     *
     * @return list<Finding>
     */
    public function visibleFor(int $userId): array
    {
        $facts = ($this->facts)();
        return $this->policy->visible($this->check->run($facts), $this->dismissals, $userId, $facts->now);
    }
    public function renderNotices(): void
    {
        if (!\current_user_can(self::CAPABILITY)) {
            return;
        }
        $anyDismissible = \false;
        foreach ($this->visibleFor(\get_current_user_id()) as $finding) {
            $dismissUrl = $finding->dismissibleDays !== null ? $this->dismissUrl($finding->code) : null;
            $anyDismissible = $anyDismissible || $dismissUrl !== null;
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- NoticeView escapa todo lo que imprime.
            echo \LTPPayments\WooCommerce\Environment\NoticeView::notice($finding->severity, \LTPPayments\WooCommerce\Environment\FindingMessages::text($finding, $this->dateFormatter()), $dismissUrl);
        }
        if ($anyDismissible) {
            \wp_enqueue_script(self::SCRIPT_HANDLE, \plugins_url('src/Environment/dismiss-notice.js', $this->mainFile), [], $this->version, \true);
        }
    }
    /** `admin-post.php?action=ltp_payments_dismiss_notice&code=…`: guarda que este usuario descartó ESTE aviso. */
    public function handleDismiss(): void
    {
        if (!\current_user_can(self::CAPABILITY)) {
            \wp_die(\esc_html__('No tienes permiso para hacer esto.', 'ltp-payments-for-woocommerce'), '', ['response' => 403]);
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- se verifica justo debajo, con el nonce de ESE aviso.
        $code = \LTPPayments\WooCommerce\Environment\FindingCode::tryFrom(isset($_GET['code']) ? \sanitize_key(\wp_unslash((string) $_GET['code'])) : '');
        if ($code === null) {
            \wp_die(\esc_html__('Aviso no válido.', 'ltp-payments-for-woocommerce'), '', ['response' => 400]);
        }
        \check_admin_referer(self::DISMISS_ACTION . '_' . $code->value);
        $facts = ($this->facts)();
        foreach ($this->check->run($facts) as $finding) {
            $until = $finding->code === $code ? $this->policy->dismissUntil($finding, $facts->now) : null;
            if ($until !== null) {
                $this->dismissals->dismiss(\get_current_user_id(), $code, $until);
            }
        }
        $back = \wp_get_referer();
        \wp_safe_redirect(is_string($back) && $back !== '' ? $back : \admin_url());
        exit;
    }
    /**
     * @param array<string, mixed> $tests
     * @return array<string, mixed>
     */
    public function addSiteHealthTest(array $tests): array
    {
        // VERIFICAR: el formato de `site_status_tests` (`direct` con `label` y `test`) y el resultado de `SiteHealthResult` en WordPress 6.6.
        if (\current_user_can(self::CAPABILITY)) {
            $tests['direct'][\LTPPayments\WooCommerce\Environment\SiteHealthResult::TEST] = ['label' => \__('Requisitos de LTP Payments', 'ltp-payments-for-woocommerce'), 'test' => [$this, 'runSiteHealthTest']];
        }
        return $tests;
    }
    /** @return array<string, mixed> */
    public function runSiteHealthTest(): array
    {
        $formatDate = $this->dateFormatter();
        return \LTPPayments\WooCommerce\Environment\SiteHealthResult::build($this->currentFindings(), static fn(\LTPPayments\WooCommerce\Environment\Finding $finding): string => \LTPPayments\WooCommerce\Environment\FindingMessages::text($finding, $formatDate));
    }
    private function dismissUrl(\LTPPayments\WooCommerce\Environment\FindingCode $code): string
    {
        return \wp_nonce_url(\add_query_arg(['action' => self::DISMISS_ACTION, 'code' => $code->value], \admin_url('admin-post.php')), self::DISMISS_ACTION . '_' . $code->value);
    }
    /** @return \Closure(string): string */
    private function dateFormatter(): \Closure
    {
        // Mediodía UTC para que la zona horaria del sitio no mueva el día. VERIFICAR: `wp_date()` y el formato de fecha del sitio.
        return static fn(string $ymd): string => (string) \wp_date((string) \get_option('date_format'), (int) \strtotime($ymd . ' 12:00:00 UTC'));
    }
    private static function instance(): self
    {
        return self::$instance ??= new self('', '', static fn(): \LTPPayments\WooCommerce\Environment\EnvironmentFacts => \LTPPayments\WooCommerce\Environment\WordPressFacts::collect());
    }
}
