<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

use LTPPaymentsVendor\LatinPay\Support\Base64Url;
/** 32 bytes aleatorios criptográficos en base64url: 43 caracteres. */
final class RandomNonceGenerator implements NonceGenerator
{
    public function generate(): string
    {
        return Base64Url::encode(random_bytes(32));
    }
    public static function __set_state(array $data): self
    {
        return new self();
    }
}
