<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * Tipo de cobro. Se pueden crear el código de pago (`01`, el de siempre) y la cuenta por cobrar (`02`).
 * El estático (`03`) lo emite LatinPay y la API lo rechaza al crear, pero puede llegar en una consulta.
 *
 * Un valor que este SDK no conoce llega como {@see self::Unknown}: un cobro creado con éxito nunca debe convertirse en una
 * excepción por un tipo nuevo. El valor original queda en `Receivable::$raw['payment_code_type']`.
 */
enum PaymentCodeType : string
{
    case PaymentCode = '01';
    case ReceivableAccount = '02';
    case Static = '03';
    /** Un tipo que este SDK aún no conoce. El valor original está en `raw`. */
    case Unknown = 'unknown';
    /** El tipo de la API, o {@see self::Unknown} si no está en el catálogo. Nunca lanza. */
    public static function fromWire(string $value): self
    {
        return self::tryFrom($value) ?? self::Unknown;
    }
}
