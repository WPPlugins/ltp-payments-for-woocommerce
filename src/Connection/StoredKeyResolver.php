<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\KeyResolver;
/**
 * El `KeyResolver` del SDK sobre las llaves públicas de LatinPay que la conexión guardó (`kid` → PEM SPKI). Un `kid`
 * desconocido devuelve `null` y el verificador responde 503 (Core reintenta: puede ser la llave nueva tras una renovación).
 *
 * No consulta a nadie: la obtención bajo demanda (P1, `signing-keys`) llegará con Core y el SDK y vivirá aquí.
 */
final class StoredKeyResolver implements KeyResolver
{
    /** @param array<string, string> $publicKeys `kid` → PEM. */
    public function __construct(private readonly array $publicKeys)
    {
    }
    public function publicKeyFor(string $kid): ?string
    {
        $pem = $this->publicKeys[$kid] ?? null;
        return is_string($pem) && $pem !== '' ? $pem : null;
    }
}
