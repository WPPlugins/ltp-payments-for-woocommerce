<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * El resultado de reclamar un pedido para crearle un cobro. `claimed` es `true` si ESTE intento creó la fila (y es el único
 * que debe llamar a Core por primera vez); `false` si el pedido ya tenía un cobro, que viene en `record` (un reintento
 * repite su cuerpo guardado; uno ya enlazado se reutiliza).
 */
final readonly class ClaimResult
{
    public function __construct(public bool $claimed, public \LTPPayments\WooCommerce\Orders\ChargeRecord $record)
    {
    }
}
