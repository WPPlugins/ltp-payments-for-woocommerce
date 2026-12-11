<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Orders\Database;
use LTPPayments\WooCommerce\Orders\Maintenance;
use LTPPayments\WooCommerce\Orders\Schema;
/**
 * La entrada de `Webhooks` para la raíz de composición: las tablas, su retención y el receptor
 * `POST /wp-json/ltp-payments/v1/webhook` ({@see WebhookEndpoint}), que verifica con el `EventVerifier` de
 * `Connection\LatinPayAccess` (las llaves de la conexión real) y aplica los eventos bajo cerrojo.
 */
final class Webhooks
{
    /** Los eventos ya procesados y los huérfanos se conservan este tiempo. */
    public const EVENT_RETENTION_DAYS = 30;
    /** La dirección pública del receptor, la que «Conectar» registra en LatinPay como `webhook_url` (WC6). */
    public static function url(): string
    {
        return \rest_url(\LTPPayments\WooCommerce\Webhooks\WebhookEndpoint::ROUTE_NAMESPACE . \LTPPayments\WooCommerce\Webhooks\WebhookEndpoint::ROUTE);
    }
    public static function schema(): Schema
    {
        return new \LTPPayments\WooCommerce\Webhooks\WebhookSchema();
    }
    public static function stores(Database $database, Clock $clock): \LTPPayments\WooCommerce\Webhooks\WebhookStores
    {
        return new \LTPPayments\WooCommerce\Webhooks\WebhookStores(new \LTPPayments\WooCommerce\Webhooks\DatabaseNonceStore($database, $clock), new \LTPPayments\WooCommerce\Webhooks\DatabaseEventStore($database, $clock), new \LTPPayments\WooCommerce\Webhooks\DatabasePaymentLedger($database, $clock));
    }
    /**
     * Engancha a la tarea diaria (mantenimiento local: sin red) el reintento de los avisos sin enlazar, con su alerta si
     * pasan de 24 h, y la limpieza de `Webhooks`. El libro de pagos NO se purga: es el registro de lo cobrado y crece solo
     * con los pagos.
     */
    public static function register(\LTPPayments\WooCommerce\Webhooks\WebhookStores $stores, Clock $clock): void
    {
        $endpoint = \LTPPayments\WooCommerce\Webhooks\WebhookEndpoint::register(stores: $stores, clock: $clock);
        \add_action(Maintenance::HOOK, static function () use ($stores, $endpoint): void {
            // Primero se reintentan los avisos sin enlazar (y se avisa de los viejos), DESPUÉS se aplica la retención.
            try {
                $endpoint->retryPendingLinks();
            } catch (\Throwable $error) {
                if (\function_exists('wc_get_logger')) {
                    \wc_get_logger()->error('No se pudieron reintentar los avisos sin enlazar: ' . $error->getMessage(), ['source' => 'ltp-payments']);
                }
            }
            $stores->nonces->purgeExpired();
            $stores->events->purgeOlderThan(self::EVENT_RETENTION_DAYS);
        });
    }
}
