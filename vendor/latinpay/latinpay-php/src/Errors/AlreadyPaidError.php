<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** `31`: el cobro ya fue pagado. */
final class AlreadyPaidError extends ApiError
{
    public const CODE = '31';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
