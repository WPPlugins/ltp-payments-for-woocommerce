<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** El reloj real del servidor, en UTC. */
final class SystemClock implements \LTPPayments\WooCommerce\Connection\Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
