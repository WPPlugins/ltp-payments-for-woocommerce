<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `invalid_grant` (HTTP 400): el código no existe, venció, ya se usó, o no coinciden `redirect_uri`, `site_url` o el
 * `code_verifier`. Hay que empezar de nuevo desde el paso 1.
 */
final class InvalidGrantError extends ConnectionError
{
    public const ERROR = 'invalid_grant';
    public function __construct(?int $httpStatus = 400, ?string $description = null)
    {
        parent::__construct('El código de autorización no es válido, venció o ya se usó (invalid_grant). Empieza la conexión de nuevo.', self::ERROR, $httpStatus, $description);
    }
}
