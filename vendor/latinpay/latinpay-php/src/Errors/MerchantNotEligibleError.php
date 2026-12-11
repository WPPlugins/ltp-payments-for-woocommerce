<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `merchant_not_eligible` (HTTP 403): el comercio no está verificado. Muestra «Tu comercio aún no puede conectar
 * tiendas».
 */
final class MerchantNotEligibleError extends ConnectionError
{
    public const ERROR = 'merchant_not_eligible';
    public function __construct(?int $httpStatus = 403, ?string $description = null)
    {
        parent::__construct('Tu comercio aún no puede conectar tiendas (merchant_not_eligible).', self::ERROR, $httpStatus, $description);
    }
}
