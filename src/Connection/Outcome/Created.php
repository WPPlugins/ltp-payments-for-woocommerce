<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection\Outcome;

use LTPPayments\WooCommerce\Connection\ChargeOutcome;
/** El cobro existe. `lookupCode` es EL código que se le muestra al cliente; `paymentUrl` es la página pública de pago. */
final readonly class Created implements ChargeOutcome
{
    /**
     * @param string|null $expiresAt Vencimiento de la orden de pago tal como lo devolvió Core.
     * @param bool $replayed `true` si Core devolvió un cobro ya creado con la misma clave (una repetición).
     * @param string|null $pendingDeletionAt Cuándo borrará Core este cobro (ISO-8601) si tiene el borrado diferido programado: un replay
     *                                      lo avisa y el cobro ya no sirve (se pide otro con una clave nueva). `null` si no llega o no aplica.
     */
    public function __construct(public string $receivableId, public string $lookupCode, public ?string $paymentUrl, public ?string $expiresAt, public bool $replayed = \false, public ?string $pendingDeletionAt = null)
    {
    }
    /** ¿Core ya programó el borrado de este cobro? Entonces no es utilizable: el cliente recibiría un código condenado. */
    public function isDoomed(): bool
    {
        return $this->pendingDeletionAt !== null;
    }
}
