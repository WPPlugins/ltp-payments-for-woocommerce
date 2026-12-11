<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `42`: límite de solicitudes excedido. La petición NO se procesó.
 *
 * `$retryAfterSeconds` sale de la cabecera `retry-after` y es `null` si falta o no es un entero.
 */
final class RateLimitedError extends ApiError
{
    public const CODE = '42';
    public function __construct(string $description, public readonly ?int $retryAfterSeconds = null, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
