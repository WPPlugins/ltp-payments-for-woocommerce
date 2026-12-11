<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Money;

/**
 * Un importe que no se puede representar sin perder información.
 *
 * `reason` es un código estable para probar y para decidir qué mostrar; el mensaje es solo para el registro.
 */
final class InvalidMoney extends \InvalidArgumentException
{
    public const NOT_A_NUMBER = 'not_a_number';
    public const NOT_FINITE = 'not_finite';
    public const NEGATIVE = 'negative';
    public const TOO_MANY_DECIMALS = 'too_many_decimals';
    public const TOO_LARGE = 'too_large';
    public const INVALID_CURRENCY = 'invalid_currency';
    public const CURRENCY_MISMATCH = 'currency_mismatch';
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
    /** Recorta el valor que se cita en el mensaje: puede venir de una tienda mal configurada. */
    public static function excerpt(string $value): string
    {
        return strlen($value) > 32 ? substr($value, 0, 32) . '…' : $value;
    }
}
