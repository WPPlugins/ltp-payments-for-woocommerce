<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Money\Money;
/** Lo que la decisión necesita saber del pedido de WooCommerce; no es el `WC_Order`. */
final readonly class OrderSnapshot
{
    /**
     * @param Money $total El total del pedido, con su moneda.
     * @param bool $paid `true` si WooCommerce lo considera pagado (p. ej. `is_paid()`), aunque su estado sea otro.
     */
    public function __construct(public \LTPPayments\WooCommerce\Orders\OrderStatus $status, public Money $total, public bool $paid = \false)
    {
    }
    /** Pagado por estado (`processing`, `completed`) o porque alguien lo marcó pagado a mano (§7.8-7). */
    public function isAlreadyPaid(): bool
    {
        return $this->paid || $this->status->isPaidState();
    }
}
