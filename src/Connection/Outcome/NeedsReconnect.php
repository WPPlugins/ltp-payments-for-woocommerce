<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection\Outcome;

use LTPPayments\WooCommerce\Connection\ChargeOutcome;
/** La credencial ya no sirve (códigos `40`, `41` o `46` de Core): el método deja de mostrarse y el administrador reconecta. */
final readonly class NeedsReconnect implements ChargeOutcome
{
    public function __construct(public string $apiCode)
    {
    }
}
