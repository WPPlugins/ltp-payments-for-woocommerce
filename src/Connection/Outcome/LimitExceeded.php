<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection\Outcome;

use LTPPayments\WooCommerce\Connection\ChargeOutcome;
/**
 * Se superó un cupo de la tienda (deudas por día, monto por deuda o por día; DECISIONES §4.2).
 *
 * Todavía no existe un error del SDK que lo exprese, así que {@see \LTPPayments\WooCommerce\Connection\OutcomeTranslator}
 * aún no lo produce. El tipo existe para que el resto del plugin ya lo maneje.
 */
final readonly class LimitExceeded implements ChargeOutcome
{
    public function __construct(public string $reason = '')
    {
    }
}
