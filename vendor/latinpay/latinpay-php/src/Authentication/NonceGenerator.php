<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

/**
 * Genera el `X-LP-Nonce`: de 16 a 64 caracteres `A-Z a-z 0-9 _ -`, DISTINTO en cada petición (incluso si el integrador repite una llamada a mano).
 * Se puede sustituir en las pruebas.
 */
interface NonceGenerator
{
    public function generate(): string;
}
