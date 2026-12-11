<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * Si el banco ya conoce el cobro. `null` (sin dato) se representa como la ausencia del valor.
 *
 * Un valor que este SDK no conoce llega como {@see self::Unknown} (distinto de `null`) y el valor original queda en
 * `Receivable::$raw['bank_publication']`.
 */
enum BankPublication : string
{
    case Published = 'published';
    case Pending = 'pending';
    case Undelivered = 'undelivered';
    case Rejected = 'rejected';
    /** Un valor que este SDK aún no conoce. El valor original está en `raw`. */
    case Unknown = 'unknown';
    /** El valor de la API, o {@see self::Unknown} si no está en el catálogo. Nunca lanza. */
    public static function fromWire(string $value): self
    {
        return self::tryFrom($value) ?? self::Unknown;
    }
}
