<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `temporarily_unavailable` (HTTP 503): el Portal no pudo terminar la conexión. **El código ya se consumió**: no repitas
 * el canje (fallaría con `invalid_grant`); empieza la conexión de nuevo más tarde.
 */
final class ConnectionUnavailableError extends ConnectionError
{
    public const ERROR = 'temporarily_unavailable';
    public function __construct(?int $httpStatus = 503, ?string $description = null)
    {
        parent::__construct('El Portal no está disponible y el código de autorización ya se consumió' . ' (temporarily_unavailable). Empieza la conexión de nuevo más tarde.', self::ERROR, $httpStatus, $description);
    }
}
