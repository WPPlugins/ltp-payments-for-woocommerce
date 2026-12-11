<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `invalid_request` (HTTP 400): al canje le falta un campo o tiene otro tipo. Es un error de programación: no se
 * reintenta.
 */
final class InvalidConnectRequestError extends ConnectionError
{
    public const ERROR = 'invalid_request';
    public function __construct(?int $httpStatus = 400, ?string $description = null)
    {
        parent::__construct('El Portal rechazó el canje por un campo ausente o inválido (invalid_request). Es un error de' . ' programación.', self::ERROR, $httpStatus, $description);
    }
}
