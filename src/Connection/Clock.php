<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * El reloj del plugin, inyectable para probar vencimientos y ventanas sin esperar. Vive aquí porque `Connection` es la
 * carpeta que todas las demás pueden usar (diseño §3); `Checkout\Clock` lo extiende.
 */
interface Clock
{
    public function now(): \DateTimeImmutable;
}
