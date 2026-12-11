<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** `32`: hay una operación en curso sobre el cobro. Repetir con la misma `Idempotency-Key` tiene sentido (el SDK no reintenta). */
final class OperationInProgressError extends ApiError
{
    public const CODE = '32';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
