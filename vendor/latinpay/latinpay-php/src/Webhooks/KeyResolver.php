<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

/**
 * Dado el `kid` de `X-LatinPay-Key-Id`, devuelve la llave pública de LatinPay con la que se verifica el aviso.
 *
 * Las llaves se obtienen del Portal Comercio. La general de LatinPay dura un año y se renueva 15 días antes de vencer; la
 * anterior sigue valiendo unos 15 días, por eso se elige por `kid`. Conviene guardarla en caché unos 5 minutos.
 *
 * Una tienda conectada con «Solo cobros» usa {@see CheckoutKeyResolver}: las recibe en el canje y las refresca de Core, con su
 * credencial, solo ante un `kid` desconocido.
 */
interface KeyResolver
{
    /** La llave pública en PEM SPKI, o `null` si el `kid` no se conoce. */
    public function publicKeyFor(string $kid): ?string;
}
