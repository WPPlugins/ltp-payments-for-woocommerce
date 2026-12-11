<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Adapta el {@see Clock} del plugin al reloj del SDK (segundos UNIX). */
final class SdkClock implements \LTPPaymentsVendor\LatinPay\Support\Clock
{
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\Clock $clock)
    {
    }
    public function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
