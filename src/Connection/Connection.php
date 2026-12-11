<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * La entrada pública de `Connection` para la raíz de composición y para las funcionalidades que pueden usarla (diseño §3).
 * La entrada «lógica» es {@see LatinPayAccess}; esta clase la construye y la registra con WordPress.
 *
 * Las credenciales salen SOLO de «Conectar con LatinPay» ({@see ConnectFlow}, guardadas y leídas por {@see ConnectSource}).
 * Las direcciones del Portal son fijas ({@see PortalEndpoints}); solo el modo desarrollo las cambia.
 */
final class Connection
{
    private static ?self $instance = null;
    private function __construct(private readonly \LTPPayments\WooCommerce\Connection\LatinPayAccess $access, private readonly \LTPPayments\WooCommerce\Connection\ConnectionAdmin $admin, private readonly \LTPPayments\WooCommerce\Connection\Clock $clock)
    {
    }
    /**
     * Construye el acceso a LatinPay y registra las acciones y los avisos del administrador. Se llama una vez, desde
     * `Plugin::boot()`.
     *
     * @param NonceRegistry $nonces Los nonces de los avisos (sobre la base de datos; los da `Webhooks`).
     * @param ProcessedEvents $events Los eventos ya procesados (los da `Webhooks`).
     * @param (\Closure(): void)|null $disableMethod Deshabilita el método de pago al desconectar (lo cablea `Plugin`).
     * @param string $pluginVersion La versión del plugin, para el `User-Agent`.
     * @param (\Closure(): string)|null $returnPage La página de la conexión en el administrador (la da `Settings`).
     * @param (\Closure(): string)|null $webhookUrl La ruta REST del receptor (la da `Webhooks`, WC6).
     */
    public static function register(\LTPPayments\WooCommerce\Connection\NonceRegistry $nonces, \LTPPayments\WooCommerce\Connection\ProcessedEvents $events, ?\Closure $disableMethod = null, string $pluginVersion = '', ?\Closure $returnPage = null, ?\Closure $webhookUrl = null): \LTPPayments\WooCommerce\Connection\LatinPayAccess
    {
        $options = new \LTPPayments\WooCommerce\Connection\WpOptionStore();
        $keys = new \LTPPayments\WooCommerce\Connection\EncryptedKeyStore($options, \LTPPayments\WooCommerce\Connection\EncryptionKey::forWordPress());
        $store = new \LTPPayments\WooCommerce\Connection\ConnectionStore($options);
        $clock = new \LTPPayments\WooCommerce\Connection\SystemClock();
        $portal = \LTPPayments\WooCommerce\Connection\PortalEndpoints::fromWordPress();
        $userAgent = $pluginVersion !== '' ? 'ltp-payments-for-woocommerce/' . $pluginVersion : '';
        // VERIFICAR: que el `site_url` de la conexión sea `home_url()` (la dirección pública, de la que sale `rest_url()`) y no `site_url()`.
        $connect = new \LTPPayments\WooCommerce\Connection\ConnectSource($store, $keys, $clock, static fn(): string => \home_url('/'), static fn(): array => \LTPPayments\WooCommerce\Connection\LatinPayKeys::fromWordPress($portal), $portal->development);
        $transport = static fn(\LTPPayments\WooCommerce\Connection\Credentials $credentials): \LTPPaymentsVendor\LatinPay\Http\Transport => \LTPPayments\WooCommerce\Connection\WpTransport::wordPress($credentials->allowInsecureHttp);
        // Llaves de webhook: las del canje y, ante un `kid` desconocido, las vigentes de Core (P1, `CheckoutKeyResolver`).
        $webhookKeys = new \LTPPayments\WooCommerce\Connection\CheckoutWebhookKeys($connect, $options, static fn(\LTPPayments\WooCommerce\Connection\Credentials $credentials): \LTPPaymentsVendor\LatinPay\CheckoutClient => \LTPPayments\WooCommerce\Connection\SdkLatinPayAccess::client($credentials, $transport($credentials), $userAgent), $clock);
        $access = new \LTPPayments\WooCommerce\Connection\SdkLatinPayAccess($connect, $nonces, $events, $transport, $clock, $userAgent, webhookKeys: $webhookKeys);
        $flow = new \LTPPayments\WooCommerce\Connection\ConnectFlow($portal, new \LTPPayments\WooCommerce\Connection\PendingConnections($options, $clock), $store, $keys, $clock, \LTPPayments\WooCommerce\Connection\WpTransport::wordPress($portal->development), $userAgent);
        $admin = new \LTPPayments\WooCommerce\Connection\ConnectionAdmin(new \LTPPayments\WooCommerce\Connection\Disconnection($store, $keys, $disableMethod), $flow, $access, $portal, $returnPage ?? static fn(): string => \admin_url(), $webhookUrl ?? static fn(): string => \rest_url('ltp-payments/v1/webhook'));
        $admin->register();
        self::$instance = new self($access, $admin, $clock);
        return $access;
    }
    /** El acceso a LatinPay ya construido. @throws \LogicException Si se pide antes de `register()`. */
    public static function access(): \LTPPayments\WooCommerce\Connection\LatinPayAccess
    {
        if (self::$instance === null) {
            throw new \LogicException('Connection::register() no se ha llamado todavía.');
        }
        return self::$instance->access;
    }
    public static function status(): \LTPPayments\WooCommerce\Connection\ConnectionStatus
    {
        return self::access()->status();
    }
    /** Los minutos que le quedan al «Conectar» pendiente del administrador actual, o `null` si no tiene uno. */
    public static function pendingMinutesLeft(): ?int
    {
        return self::$instance?->admin->pendingMinutesLeft(self::$instance->clock);
    }
    /** El formulario de contingencia: adónde se envía (POST) y sus campos ocultos; el código va en {@see self::codeField()}. */
    public static function codeFormAction(): string
    {
        return \LTPPayments\WooCommerce\Connection\ConnectionAdmin::codeFormAction();
    }
    /** @return array<string, string> */
    public static function codeFormFields(): array
    {
        return \LTPPayments\WooCommerce\Connection\ConnectionAdmin::codeFormFields();
    }
    public static function codeField(): string
    {
        return \LTPPayments\WooCommerce\Connection\ConnectionAdmin::CODE_FIELD;
    }
    public static function connectUrl(): string
    {
        return \LTPPayments\WooCommerce\Connection\ConnectionAdmin::connectUrl();
    }
    public static function disconnectUrl(): string
    {
        return \LTPPayments\WooCommerce\Connection\ConnectionAdmin::disconnectUrl();
    }
    public static function statusLabel(\LTPPayments\WooCommerce\Connection\ConnectionState $state): string
    {
        return \LTPPayments\WooCommerce\Connection\ConnectionMessages::statusLabel($state);
    }
    /** El texto de aviso que corresponde a un estado (por ejemplo «vence en 7 días»), o `null` si no hay ninguno. */
    public static function noticeText(\LTPPayments\WooCommerce\Connection\ConnectionStatus $status): ?string
    {
        $notice = \LTPPayments\WooCommerce\Connection\ConnectionNotice::forStatus($status);
        return $notice === null ? null : \LTPPayments\WooCommerce\Connection\ConnectionMessages::notice($notice);
    }
    /** `store.credential_revoked` verificado: la credencial ya no sirve. Lo llama `Webhooks`. */
    /** El origen del secreto que cifra la llave privada, en texto (constante, variable de entorno o salts). */
    public static function secretOriginText(): string
    {
        return \LTPPayments\WooCommerce\Connection\ConnectionMessages::secretOrigin(\LTPPayments\WooCommerce\Connection\EncryptionKey::forWordPress()->origin());
    }
    public static function markRevoked(): void
    {
        (new \LTPPayments\WooCommerce\Connection\ConnectionStore(new \LTPPayments\WooCommerce\Connection\WpOptionStore()))->markRevoked();
    }
    /** `webhook.test` verificado: la conexión pasa de «verificando webhook» a «conectada» (FL16). Lo llama `Webhooks`. */
    public static function markWebhookVerified(): void
    {
        (new \LTPPayments\WooCommerce\Connection\ConnectionStore(new \LTPPayments\WooCommerce\Connection\WpOptionStore()))->markWebhookVerified();
    }
    /** Core rechazó la credencial al crear un cobro (40, 41 o 46): el método deja de ofrecerse hasta reconectar. Lo llama `Checkout`. */
    public static function markNeedsReconnect(): void
    {
        (new \LTPPayments\WooCommerce\Connection\ConnectionStore(new \LTPPayments\WooCommerce\Connection\WpOptionStore()))->markNeedsReconnect();
    }
    /** Desinstalar: borra SIEMPRE la llave privada guardada (de este sitio). */
    public static function wipeKey(): void
    {
        (new \LTPPayments\WooCommerce\Connection\EncryptedKeyStore(new \LTPPayments\WooCommerce\Connection\WpOptionStore(), \LTPPayments\WooCommerce\Connection\EncryptionKey::forWordPress()))->wipe();
        // Y cualquier «Conectar» a medias (lleva el `code_verifier`).
        (new \LTPPayments\WooCommerce\Connection\WpOptionStore())->delete(\LTPPayments\WooCommerce\Connection\PendingConnections::OPTION);
    }
    /** Desinstalar con borrado de datos: elimina el registro de la conexión (de este sitio). */
    public static function deleteRecord(): void
    {
        (new \LTPPayments\WooCommerce\Connection\ConnectionStore(new \LTPPayments\WooCommerce\Connection\WpOptionStore()))->delete();
        (new \LTPPayments\WooCommerce\Connection\WpOptionStore())->delete(\LTPPayments\WooCommerce\Connection\OptionWebhookKeyStore::OPTION);
    }
}
