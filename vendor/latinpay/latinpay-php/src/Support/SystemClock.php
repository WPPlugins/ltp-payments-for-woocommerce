<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Support;

/** El reloj del sistema. */
final class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
    public static function __set_state(array $data): self
    {
        return new self();
    }
}
