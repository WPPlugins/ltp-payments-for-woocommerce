<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** `30`: el recurso no existe (o existe pero no es del comercio). */
final class NotFoundError extends ApiError
{
    public const CODE = '30';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
