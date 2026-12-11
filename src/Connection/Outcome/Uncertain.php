<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection\Outcome;

use LTPPayments\WooCommerce\Connection\ChargeOutcome;
/**
 * No se sabe si Core creó el cobro (tiempo agotado, corte, 5xx o cuerpo ilegible). NUNCA se asume que falló.
 *
 * No hay ruta de lectura para consultar (D-25): el siguiente intento repite la misma petición con la misma clave y el
 * mismo cuerpo guardado; Core devuelve el cobro ya creado (FL5).
 */
final readonly class Uncertain implements ChargeOutcome
{
    /**
     * @param string $reason Por qué no se sabe (`timeout`, `connection_error`, `http_5xx`, `unreadable_body`).
     * @param string|null $idempotencyKey La clave de la llamada, si el SDK la adjuntó al error.
     */
    public function __construct(public string $reason, public ?string $idempotencyKey = null)
    {
    }
}
