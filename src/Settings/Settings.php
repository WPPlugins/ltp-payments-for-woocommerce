<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Settings;

use LTPPayments\WooCommerce\Connection\Connection;
use LTPPayments\WooCommerce\Environment\Environment;
/**
 * La entrada pública de `Settings` (diseño §3, WC9): los ajustes del comerciante.
 *
 * Qué hay: título, descripción, vigencia del código (de 1 a 72 h, 24 por defecto), estado de espera del pedido y la opción de
 * borrar los datos al desinstalar. Qué NO hay, a propósito: selector de entorno (C6) y ajuste de comisión (FL9, fase F8).
 *
 * La pasarela (`Checkout`, fase siguiente) no puede importar esta carpeta (§3): la raíz de composición le pasa estos campos.
 * Esta carpeta solo depende de `Connection` y `Environment`.
 */
final class Settings
{
    /** El identificador de la pasarela de WooCommerce; también da nombre a la opción y a la sección de ajustes. */
    public const GATEWAY_ID = 'ltp_payments';
    public const OPTION = 'woocommerce_ltp_payments_settings';
    /** Tipo de campo propio que dibuja el bloque de conexión (la pasarela implementa `generate_ltp_payments_connection_html`). */
    public const CONNECTION_FIELD_TYPE = 'ltp_payments_connection';
    /**
     * Engancha el enlace «Ajustes» de la lista de plugins y la página WooCommerce › LatinPay (estado de la conexión, botones y
     * campo de contingencia). Se llama una vez, desde `Plugin::boot()`.
     */
    private static string $mainFile = '';
    private static string $version = '';
    public static function register(string $mainFile, string $version = ''): void
    {
        self::$mainFile = $mainFile;
        self::$version = $version;
        \add_filter('plugin_action_links_' . \plugin_basename($mainFile), static function (array $links): array {
            return ['<a href="' . \esc_url(self::connectionPageUrl()) . '">' . \esc_html__('Ajustes', 'ltp-payments-for-woocommerce') . '</a>', ...$links];
        });
        // Después del menú de WooCommerce (prioridad 9 en `admin_menu`).
        \add_action('admin_menu', static function (): void {
            \add_submenu_page('woocommerce', \__('LTP Payments', 'ltp-payments-for-woocommerce'), \__('LTP Payments', 'ltp-payments-for-woocommerce'), 'manage_woocommerce', self::PAGE_SLUG, [self::class, 'renderConnectionPage']);
        }, 60);
    }
    /** La página WooCommerce › LatinPay: adonde vuelve cada acción de la conexión. */
    public static function connectionPageUrl(): string
    {
        return \admin_url('admin.php?page=' . self::PAGE_SLUG);
    }
    /** Dibuja la página de la conexión. Solo para quien tiene `manage_woocommerce` (lo exige también el menú). */
    public static function renderConnectionPage(): void
    {
        if (!\current_user_can('manage_woocommerce')) {
            return;
        }
        // Todo lo que se imprime ya va escapado por ConnectionBlock.
        echo '<div class="wrap"><h1>' . \esc_html__('LTP Payments', 'ltp-payments-for-woocommerce') . '</h1>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo self::connectionBlockHtml();
        if (Connection::pendingMinutesLeft() !== null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo \LTPPayments\WooCommerce\Settings\ConnectionBlock::codeFormHtml(Connection::codeFormAction(), Connection::codeFormFields(), Connection::codeField());
        }
        self::renderEnvironmentBlock();
        echo '</div>';
    }
    /** El identificador de la página propia de la conexión (WooCommerce › LatinPay). */
    public const PAGE_SLUG = 'ltp-payments';
    /** La página de ajustes del método de pago. */
    public static function settingsUrl(): string
    {
        return \admin_url('admin.php?page=wc-settings&tab=checkout&section=' . self::GATEWAY_ID);
    }
    /**
     * Los campos del método de pago, en el formato de `WC_Payment_Gateway::$form_fields`. Se llama tarde (`init_form_fields`),
     * cuando WordPress ya cargó los idiomas.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function formFields(): array
    {
        return ['connection' => ['title' => \__('Conexión', 'ltp-payments-for-woocommerce'), 'type' => self::CONNECTION_FIELD_TYPE], 'enabled' => ['title' => \__('Habilitar', 'ltp-payments-for-woocommerce'), 'type' => 'checkbox', 'label' => \__('Habilitar LatinPay como método de pago', 'ltp-payments-for-woocommerce'), 'default' => 'no'], 'title' => ['title' => \__('Título', 'ltp-payments-for-woocommerce'), 'type' => 'text', 'description' => \__('Lo que ve el cliente al elegir cómo pagar.', 'ltp-payments-for-woocommerce'), 'default' => self::defaultTitle(), 'desc_tip' => \true], 'description' => ['title' => \__('Descripción', 'ltp-payments-for-woocommerce'), 'type' => 'textarea', 'description' => \__('Texto bajo el título en el checkout.', 'ltp-payments-for-woocommerce'), 'default' => self::defaultDescription(), 'desc_tip' => \true], 'validity_hours' => ['title' => \__('Vigencia del código (horas)', 'ltp-payments-for-woocommerce'), 'type' => 'number', 'description' => \__('Cuánto tiempo puede el cliente pagar con el código. De 1 a 72 horas.', 'ltp-payments-for-woocommerce'), 'default' => (string) \LTPPayments\WooCommerce\Settings\SettingsValues::DEFAULT_VALIDITY_HOURS, 'desc_tip' => \true, 'custom_attributes' => ['min' => (string) \LTPPayments\WooCommerce\Settings\SettingsValues::MIN_VALIDITY_HOURS, 'max' => (string) \LTPPayments\WooCommerce\Settings\SettingsValues::MAX_VALIDITY_HOURS, 'step' => '1']], 'waiting_status' => ['title' => \__('Estado mientras espera el pago', 'ltp-payments-for-woocommerce'), 'type' => 'select', 'description' => \__('«En espera» es lo recomendado: WooCommerce cancela solo los pedidos «pendientes de pago» a los 60 minutos y el código de LatinPay dura más.', 'ltp-payments-for-woocommerce'), 'default' => \LTPPayments\WooCommerce\Settings\WaitingStatus::OnHold->value, 'desc_tip' => \true, 'options' => [\LTPPayments\WooCommerce\Settings\WaitingStatus::OnHold->value => \__('En espera (recomendado)', 'ltp-payments-for-woocommerce'), \LTPPayments\WooCommerce\Settings\WaitingStatus::Pending->value => \__('Pendiente de pago', 'ltp-payments-for-woocommerce')]], 'delete_data_on_uninstall' => ['title' => \__('Al desinstalar', 'ltp-payments-for-woocommerce'), 'type' => 'checkbox', 'label' => \__('Borrar también los datos del plugin (cobros, pagos y eventos)', 'ltp-payments-for-woocommerce'), 'description' => \__('La llave privada guardada se borra siempre. Los datos solo se borran si marcas esto.', 'ltp-payments-for-woocommerce'), 'default' => 'no', 'desc_tip' => \true]];
    }
    /**
     * Lee los ajustes guardados con tipos, saneados y dentro de sus límites.
     *
     * @param array<mixed> $stored Lo guardado por WooCommerce (`$gateway->settings`).
     */
    public static function values(array $stored): \LTPPayments\WooCommerce\Settings\SettingsValues
    {
        return \LTPPayments\WooCommerce\Settings\SettingsValues::fromStored($stored, self::defaultTitle(), self::defaultDescription());
    }
    /** Los ajustes guardados de este sitio, ya leídos. */
    public static function current(): \LTPPayments\WooCommerce\Settings\SettingsValues
    {
        $stored = \get_option(self::OPTION, []);
        return self::values(is_array($stored) ? $stored : []);
    }
    /**
     * Valida la vigencia que escribió el administrador al guardar.
     *
     * @throws \InvalidArgumentException Con el mensaje que se muestra al administrador, si no es un entero de 1 a 72.
     */
    public static function validateValidityHours(mixed $raw): int
    {
        $hours = \LTPPayments\WooCommerce\Settings\SettingsValues::parseValidityHours($raw);
        if ($hours === null) {
            throw new \InvalidArgumentException(\__('La vigencia del código debe ser un número entero de horas, de 1 a 72.', 'ltp-payments-for-woocommerce'));
        }
        return $hours;
    }
    /** El bloque de estado de la conexión para la página de ajustes, ya escapado. */
    public static function connectionBlockHtml(): string
    {
        $status = Connection::status();
        if (self::$mainFile !== '' && \function_exists('wp_enqueue_script') && \function_exists('plugins_url')) {
            \wp_enqueue_script('ltp-payments-connect-tab', \plugins_url('src/Settings/connect-tab.js', self::$mainFile), [], self::$version, \true);
        }
        return \LTPPayments\WooCommerce\Settings\ConnectionBlock::html($status, Connection::statusLabel($status->state), Connection::noticeText($status), Connection::pendingMinutesLeft(), Connection::connectUrl(), Connection::disconnectUrl(), Connection::secretOriginText());
    }
    /** El bloque persistente de avisos de entorno para la página de ajustes (de `Environment`). */
    public static function renderEnvironmentBlock(): void
    {
        Environment::renderPersistentBlock();
    }
    /** Los ajustes con el método de pago deshabilitado (lógica pura de {@see self::disableMethod()}). */
    public static function withMethodDisabled(array $stored): array
    {
        $stored['enabled'] = 'no';
        return $stored;
    }
    /** Deshabilita el método de pago de esta tienda («Desconectar»). */
    public static function disableMethod(): void
    {
        $stored = \get_option(self::OPTION, []);
        \update_option(self::OPTION, self::withMethodDisabled(is_array($stored) ? $stored : []));
    }
    /** ¿Pidió el administrador borrar los datos al desinstalar? */
    public static function deleteDataOnUninstall(): bool
    {
        return self::current()->deleteDataOnUninstall;
    }
    /** Desinstalar con borrado de datos: elimina los ajustes guardados (de este sitio). */
    public static function deleteOptions(): void
    {
        \delete_option(self::OPTION);
    }
    private static function defaultTitle(): string
    {
        return \__('LatinPay (código de pago)', 'ltp-payments-for-woocommerce');
    }
    private static function defaultDescription(): string
    {
        return \__('Paga con un código desde la app móvil, la banca por internet o el cajero de cualquier banco.', 'ltp-payments-for-woocommerce');
    }
}
