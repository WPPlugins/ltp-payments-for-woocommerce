<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Responses;

/**
 * Cómo va el comercio en el minuto actual. Sale de las cabeceras `x-ratelimit-limit`, `x-ratelimit-remaining`,
 * `x-ratelimit-reset` y `retry-after` (esta última solo en un `42`). Cada valor es `null` si la cabecera falta o no es
 * un entero.
 */
final readonly class RateLimitInfo
{
    public function __construct(public ?int $limit = null, public ?int $remaining = null, public ?int $resetSeconds = null, public ?int $retryAfterSeconds = null)
    {
    }
}
