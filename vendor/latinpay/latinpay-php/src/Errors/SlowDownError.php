<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `slow_down` (HTTP 429): demasiados canjes. Es el único error de la conexión en el que se puede repetir **el mismo** canje
 * (mismo código, mismo `code_verifier`), después de esperar y solo si el código no venció (vale 10 minutos). El SDK no espera
 * ni repite por su cuenta.
 *
 * `$retryAfterSeconds` sale de la cabecera `retry-after` y es `null` si falta o no es un entero.
 */
final class SlowDownError extends ConnectionError
{
    public const ERROR = 'slow_down';
    public function __construct(public readonly ?int $retryAfterSeconds = null, ?int $httpStatus = 429, ?string $description = null)
    {
        parent::__construct('El Portal pide esperar antes de repetir el canje (slow_down).', self::ERROR, $httpStatus, $description);
    }
}
