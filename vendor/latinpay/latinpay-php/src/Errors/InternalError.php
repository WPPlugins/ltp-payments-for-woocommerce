<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** `99`: error interno de la API. Repetir con la misma `Idempotency-Key` tiene sentido (el SDK no reintenta). */
final class InternalError extends ApiError
{
    public const CODE = '99';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
