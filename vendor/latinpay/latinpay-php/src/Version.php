<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay;

/** La versión del SDK y la del contrato de la API con la que se probó. */
final class Version
{
    public const SDK = '0.2.0';
    /** Coincide con spec/CONTRACT_VERSION. */
    public const CONTRACT = '1.0.0 rev 2';
    /** `latinpay-php/<versión> (php <versión de PHP>)`, como pide spec/behavior/06-api-publica.md. */
    public static function userAgent(string $suffix = ''): string
    {
        $base = sprintf('latinpay-php/%s (php %s)', self::SDK, \PHP_VERSION);
        return $suffix === '' ? $base : $base . ' ' . $suffix;
    }
}
