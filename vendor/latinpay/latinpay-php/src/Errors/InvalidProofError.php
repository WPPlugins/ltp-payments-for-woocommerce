<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `invalid_proof` (HTTP 400): la prueba de posesión no verifica o la hora está fuera de ±300 s. Revisa el reloj del
 * servidor y empieza de nuevo (el código ya se consumió).
 */
final class InvalidProofError extends ConnectionError
{
    public const ERROR = 'invalid_proof';
    public function __construct(?int $httpStatus = 400, ?string $description = null)
    {
        parent::__construct('La prueba de posesión no es válida (invalid_proof). Revisa el reloj del servidor y empieza la' . ' conexión de nuevo.', self::ERROR, $httpStatus, $description);
    }
}
