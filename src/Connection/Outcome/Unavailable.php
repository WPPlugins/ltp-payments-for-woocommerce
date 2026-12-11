<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection\Outcome;

use LTPPayments\WooCommerce\Connection\ChargeOutcome;
/**
 * Cualquier otro fallo. `reason` es un código estable para el registro (`api_99`, `signing`, `configuration`,
 * `unexpected_response`, `invalid_request`, `missing_payment_order`, `unknown`); no lleva textos de Core ni datos del pedido.
 */
final readonly class Unavailable implements ChargeOutcome
{
    public ?string $requestId;
    public bool $hasRequestId;
    public function __construct(public string $reason, public ?string $idempotencyKey = null, public ?int $httpStatus = null, ?string $requestId = null)
    {
        $normalized = $requestId !== null ? trim($requestId) : null;
        $this->requestId = $normalized !== null && $normalized !== '' ? $normalized : null;
        $this->hasRequestId = $this->requestId !== null;
    }
}
