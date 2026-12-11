<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Un cerrojo por pedido tomado (con caducidad). Se libera con {@see ChargeRepository::releaseLock()}. */
final readonly class ChargeLock
{
    public function __construct(public int $orderId, public \DateTimeImmutable $until)
    {
    }
}
