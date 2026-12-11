<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\Clock;
/**
 * La entrada pública de `Orders` (diseño §3). Conecta el ciclo de vida del pedido, la prevención de cambios en tres capas,
 * el marcador de vencimiento, el metabox del pedido y la pantalla «Requiere atención».
 */
final class Orders
{
    private static ?self $instance = null;
    private readonly \LTPPayments\WooCommerce\Orders\OrderLifecycle $lifecycle;
    private readonly \LTPPayments\WooCommerce\Orders\OrderLockdown $lockdown;
    private readonly \LTPPayments\WooCommerce\Orders\OrderScheduler $scheduler;
    private readonly \LTPPayments\WooCommerce\Orders\OrderMetabox $metabox;
    private readonly \LTPPayments\WooCommerce\Orders\AttentionAdmin $attentionAdmin;
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\ChargeRepository $charges, private readonly \LTPPayments\WooCommerce\Orders\AlertLog $alerts, private readonly Clock $clock)
    {
        $this->lifecycle = new \LTPPayments\WooCommerce\Orders\OrderLifecycle($this->charges, $this->alerts, $this->clock);
        $this->lockdown = new \LTPPayments\WooCommerce\Orders\OrderLockdown($this->charges, $this->alerts, $this->clock);
        $this->scheduler = new \LTPPayments\WooCommerce\Orders\OrderScheduler($this->charges, $this->alerts, $this->clock);
        $this->metabox = new \LTPPayments\WooCommerce\Orders\OrderMetabox($this->charges, $this->clock);
        $this->attentionAdmin = new \LTPPayments\WooCommerce\Orders\AttentionAdmin($this->alerts);
    }
    public static function register(\LTPPayments\WooCommerce\Orders\ChargeRepository $charges, \LTPPayments\WooCommerce\Orders\AlertLog $alerts, Clock $clock): self
    {
        $orders = new self($charges, $alerts, $clock);
        $orders->registerHooks();
        self::$instance = $orders;
        return $orders;
    }
    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new \LogicException('Orders no se ha registrado todavía (falta llamar a Plugin::boot()).');
        }
        return self::$instance;
    }
    public function registerHooks(): void
    {
        $this->lockdown->registerHooks();
        $this->scheduler->registerHooks();
        $this->metabox->registerHooks();
        $this->attentionAdmin->registerHooks();
        \LTPPayments\WooCommerce\Orders\PrivacyData::forWordPress($this->charges, fn(): \DateTimeImmutable => $this->clock->now())->registerHooks();
    }
    public function lifecycle(): \LTPPayments\WooCommerce\Orders\OrderLifecycle
    {
        return $this->lifecycle;
    }
    public function repository(): \LTPPayments\WooCommerce\Orders\ChargeRepository
    {
        return $this->charges;
    }
    public function alerts(): \LTPPayments\WooCommerce\Orders\AlertLog
    {
        return $this->alerts;
    }
    public function lockdown(): \LTPPayments\WooCommerce\Orders\OrderLockdown
    {
        return $this->lockdown;
    }
    public function scheduler(): \LTPPayments\WooCommerce\Orders\OrderScheduler
    {
        return $this->scheduler;
    }
}
