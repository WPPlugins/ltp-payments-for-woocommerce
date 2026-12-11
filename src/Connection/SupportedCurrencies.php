<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Receivables\Currency;
/**
 * Las monedas que acepta el SDK, como códigos. `Money` no depende del SDK: recibe esta lista inyectada y solo la usa para
 * ocultar el método de pago a tiempo (diseño §7.4). No se hardcodean PEN y USD en el plugin: salen del enum del SDK.
 */
final class SupportedCurrencies
{
    /** @return list<string> Por ejemplo `['PEN', 'USD']`. */
    public static function codes(): array
    {
        return array_map(static fn(Currency $currency): string => $currency->value, Currency::cases());
    }
}
