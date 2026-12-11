<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Support;

/**
 * Fuente de la hora, inyectable para que las pruebas controlen el tiempo (firmas, ventanas de ±120 s y ±300 s,
 * vencimiento de nonces). Devuelve segundos UNIX.
 */
interface Clock
{
    public function now(): int;
}
