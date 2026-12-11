<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** `41`: permisos insuficientes. */
final class PermissionError extends ApiError
{
    public const CODE = '41';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
