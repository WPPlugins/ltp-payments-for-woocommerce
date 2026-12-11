<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\Clock;
/**
 * Acciones diferidas locales con Action Scheduler (diseño §4.3, D-25).
 * 1. Marcador de vencimiento: marca «vencido sin confirmación» en `expires_at`; NUNCA cancela pedidos por reloj.
 * 2. Recordatorio diario de casos en «Requiere atención» al administrador.
 */
final class OrderScheduler
{
    public const HOOK_EXPIRE = 'ltp_payments_mark_charge_expired';
    public const HOOK_DAILY_REMINDER = 'ltp_payments_daily_attention_reminder';
    public const GROUP = 'ltp-payments';
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\ChargeRepository $charges, private readonly \LTPPayments\WooCommerce\Orders\AlertLog $alerts, private readonly Clock $clock)
    {
    }
    public function registerHooks(): void
    {
        // VERIFICAR: hook Action Scheduler ltp_payments_mark_charge_expired
        add_action(self::HOOK_EXPIRE, [$this, 'handleChargeExpired'], 10, 1);
        // VERIFICAR: hook Action Scheduler ltp_payments_daily_attention_reminder
        add_action(self::HOOK_DAILY_REMINDER, [$this, 'handleDailyReminder']);
        // Action Scheduler solo está listo desde `init`: programarlo en `plugins_loaded` da un aviso de WordPress en cada petición.
        add_action('init', [$this, 'ensureDailyReminderScheduled'], 20);
    }
    /**
     * Programa la verificación de vencimiento local cuando se crea un cobro.
     */
    public function scheduleExpiryCheck(int $orderId, \DateTimeImmutable $expiresAt): void
    {
        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action($expiresAt->getTimestamp(), self::HOOK_EXPIRE, ['order_id' => $orderId], self::GROUP);
        }
    }
    /**
     * Desprograma la verificación si el pedido se completó antes de vencer.
     */
    public function unscheduleExpiryCheck(int $orderId): void
    {
        if (function_exists('as_unschedule_action')) {
            as_unschedule_action(self::HOOK_EXPIRE, ['order_id' => $orderId], self::GROUP);
        }
    }
    /**
     * Asegura que exista el recordatorio diario recurrente.
     */
    public function ensureDailyReminderScheduled(): void
    {
        if (function_exists('as_has_scheduled_action') && function_exists('as_schedule_recurring_action')) {
            if (!as_has_scheduled_action(self::HOOK_DAILY_REMINDER, [], self::GROUP)) {
                $start = strtotime('tomorrow 08:00:00');
                if ($start !== \false) {
                    as_schedule_recurring_action($start, 86400, self::HOOK_DAILY_REMINDER, [], self::GROUP);
                }
            }
        }
    }
    /**
     * Manejador del marcador de vencimiento (D-25).
     */
    public function handleChargeExpired(int $orderId): void
    {
        $charge = $this->charges->findByOrder($orderId);
        if ($charge === null) {
            return;
        }
        // Si ya está pagado, expirado o anulado por Core formalmente, no hacemos nada
        if ($charge->state === \LTPPayments\WooCommerce\Orders\ChargeState::Paid || $charge->state === \LTPPayments\WooCommerce\Orders\ChargeState::Expired || $charge->state === \LTPPayments\WooCommerce\Orders\ChargeState::Cancelled) {
            return;
        }
        $now = $this->clock->now();
        // Solo marcamos si el pedido sigue sin pagar
        $this->charges->markState($orderId, \LTPPayments\WooCommerce\Orders\ChargeState::Expired, $now);
        if (function_exists('wc_get_order')) {
            $order = wc_get_order($orderId);
            if ($order !== null && method_exists($order, 'add_order_note')) {
                $order->add_order_note(__('LatinPay: El código de cobro venció sin confirmación de pago. El pedido se mantiene en espera para revisión manual.', 'ltp-payments-for-woocommerce'));
            }
        }
        $this->alerts->raise(\LTPPayments\WooCommerce\Orders\AlertKind::ExpiredUnconfirmed, $orderId, $charge->receivableId, null, ['amount' => $charge->amount->toText() . ' ' . $charge->amount->currency()]);
    }
    /**
     * Manejador del recordatorio diario: avisa en logs si hay casos abiertos.
     */
    public function handleDailyReminder(): void
    {
        $openCount = $this->alerts->countOpen();
        if ($openCount > 0 && function_exists('wc_get_logger')) {
            wc_get_logger()->info(sprintf('LatinPay: Hay %d caso(s) en «Requiere atención» pendientes de revisión.', $openCount), ['source' => 'ltp-payments']);
        }
    }
}
