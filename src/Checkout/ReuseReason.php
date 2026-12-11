<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/** Por qué {@see ChargeReuse} decidió lo que decidió (una fila de la tabla de §7.7). */
enum ReuseReason : string
{
    /** Activo, vigente, y mismo monto, moneda y carrito. */
    case Reusable = 'reusable';
    /** No hay cobro abierto. */
    case NoOpenCharge = 'no_open_charge';
    /** El cobro no está activo (ya vencido, pagado o desvinculado). */
    case NotActive = 'not_active';
    /** Venció según `expires_at`. */
    case Expired = 'expired';
    /** El monto, la moneda o el carrito cambiaron. */
    case CartChanged = 'cart_changed';
    /**
     * El monto, la moneda y el carrito coinciden, pero el cobro que se crearía ahora NO sería idéntico al guardado (cambió el
     * pagador, la descripción o una dirección), o no hay con qué compararlo (sin huella). Ante la duda, cobro nuevo.
     */
    case DataChanged = 'data_changed';
    /** Vigente, pero le queda menos del mínimo (2 h, D-24). */
    case LowValidity = 'low_validity';
}
