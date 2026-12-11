<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPayments\WooCommerce\Money\Money;
/**
 * Un aviso ya verificado, en tipos del plugin (la conversión desde los eventos del SDK es de la implementación de
 * {@see EventVerifier}, en `Connection`, la única carpeta que conoce el SDK).
 *
 * PROVISIONAL (diseño §13.1): hoy el SDK solo trae `amount`, así que la implementación pone `subtotal = amount` y
 * `commission = 0`. `merchantReference` y `storeId` llegarán con el SDK de «Solo cobros».
 */
final readonly class IncomingEvent
{
    public function __construct(public \LTPPayments\WooCommerce\Connection\EventKind $kind, public string $eventId, public string $merchantId, public ?string $receivableId = null, public ?string $paymentId = null, public ?Money $subtotal = null, public ?Money $commission = null, public ?Money $total = null, public ?string $merchantReference = null, public ?string $storeId = null)
    {
    }
}
