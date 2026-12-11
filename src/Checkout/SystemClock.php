<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/** El reloj real del servidor. */
final class SystemClock implements \LTPPayments\WooCommerce\Checkout\Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
