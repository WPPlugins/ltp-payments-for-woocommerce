<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\Clock;
/**
 * La retención diaria (diseño §5): una acción recurrente de Action Scheduler que dispara el gancho
 * {@see self::HOOK}. Es MANTENIMIENTO LOCAL: no sale a la red y nunca consulta a LatinPay (FL1). Cada funcionalidad engancha
 * su propia limpieza a ese gancho (aquí, `Orders` limpia sus cobros; `Webhooks` los suyos).
 *
 * Action Scheduler viene con WooCommerce. Si no estuviera disponible, no se programa nada y la limpieza simplemente no corre
 * (los nonces vencidos nunca bloquean: se reusan).
 */
final class Maintenance
{
    public const HOOK = 'ltp_payments_daily_maintenance';
    public const GROUP = 'ltp-payments-for-woocommerce';
    /** Los cuerpos de petición (datos del pagador) de cobros vencidos hace más de estos días se borran. */
    public const REQUEST_RETENTION_DAYS = 14;
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\ChargeRepository $charges, private readonly Clock $clock)
    {
    }
    public function registerHooks(): void
    {
        \add_action(self::HOOK, [$this, 'run']);
        // VERIFICAR: Action Scheduler solo es seguro de llamar desde `init` en adelante.
        \add_action('init', [$this, 'schedule'], 20);
    }
    /** Programa la acción diaria si no existe. */
    public function schedule(): void
    {
        if (!\function_exists('as_next_scheduled_action') || !\function_exists('as_schedule_recurring_action') && !\function_exists('LTPPaymentsVendor\as_schedule_recurring_action')) {
            return;
        }
        if (\as_next_scheduled_action(self::HOOK, [], self::GROUP) === \false) {
            \as_schedule_recurring_action(time() + 3600, 86400, self::HOOK, [], self::GROUP);
        }
    }
    /** Registra la desactivación: deja de programar la acción diaria. NO borra datos. */
    public function registerDeactivation(string $mainFile): void
    {
        \register_deactivation_hook($mainFile, [self::class, 'unschedule']);
    }
    /** Deja de programar la acción diaria (desactivar y desinstalar). */
    public static function unschedule(): void
    {
        if (\function_exists('as_unschedule_all_actions')) {
            \as_unschedule_all_actions(self::HOOK, [], self::GROUP);
        }
    }
    public function run(): void
    {
        $before = $this->clock->now()->modify('-' . self::REQUEST_RETENTION_DAYS . ' days');
        // Con el cuerpo enviado se va también el documento del pagador que pudiera quedar en el pedido (FL10).
        $orderIds = $this->charges->staleRequestOrderIds($before);
        $this->charges->purgeStaleRequests($before);
        foreach ($orderIds as $orderId) {
            \LTPPayments\WooCommerce\Orders\PayerDocument::forgetFor($orderId);
        }
    }
}
