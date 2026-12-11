<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\NonceStore;
/** Adapta el {@see NonceRegistry} del plugin al `NonceStore` del SDK. Sin lógica propia. */
final class SdkNonceStore implements NonceStore
{
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\NonceRegistry $registry)
    {
    }
    public function reserve(string $scope, string $nonce, int $ttlSeconds): bool
    {
        return $this->registry->reserve($scope, $nonce, $ttlSeconds);
    }
}
