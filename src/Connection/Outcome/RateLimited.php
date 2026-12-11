<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection\Outcome;

use LTPPayments\WooCommerce\Connection\ChargeOutcome;
/** Demasiadas peticiones: Core NO procesó esta. `retryAfterSeconds` es `null` si Core no dijo cuánto esperar. */
final readonly class RateLimited implements ChargeOutcome
{
    public function __construct(public ?int $retryAfterSeconds = null)
    {
    }
}
