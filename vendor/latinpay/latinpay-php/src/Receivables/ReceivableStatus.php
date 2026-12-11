<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * El estado de un cobro: el catálogo completo de Core (spec/behavior/03, «Consultar un cobro»).
 *
 * Un valor que este SDK no conoce NO hace fallar la lectura: llega como {@see self::Unknown} y el valor original queda en
 * `Receivable::$raw['status']` (y en `toArray()['status']`).
 */
enum ReceivableStatus : string
{
    /** Creado, sin pago. */
    case Pending = 'PENDING';
    /**
     * Abierto, con un pago parcial recibido: `remainingAmount` es lo que falta. Hoy Core no lo devuelve para los cobros `01` y
     * `02`, pero existe en su catálogo y se devolverá en versiones futuras.
     */
    case PartiallyPaid = 'PARTIALLY_PAID';
    case Paid = 'PAID';
    /** Desactivado: solo códigos estáticos y cobros con historial de pagos. */
    case Cancelled = 'CANCELLED';
    /** Venció sin pagarse. */
    case Expired = 'EXPIRED';
    /** Un estado que este SDK aún no conoce (Core añadió uno). El valor original está en `raw`. */
    case Unknown = 'UNKNOWN';
    /** El estado de la API, o {@see self::Unknown} si no está en el catálogo. Nunca lanza. */
    public static function fromWire(string $value): self
    {
        return self::tryFrom($value) ?? self::Unknown;
    }
}
