<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** `10`: un dato no es válido. `$details` es un mapa campo → mensaje(s). */
final class ValidationError extends ApiError
{
    public const CODE = '10';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
