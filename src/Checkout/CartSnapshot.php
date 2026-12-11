<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use LTPPayments\WooCommerce\Money\Money;
/** El carrito con que el cliente hace el checkout ahora. */
final readonly class CartSnapshot
{
    /**
     * @param string $cartHash `WC()->cart->get_cart_hash()`: incluye contenido y total.
     * @param string|null $fingerprint La huella HMAC del cobro que se crearía ahora (ver {@see ChargeFingerprint}); `null` si no se
     *                                 puede calcular (sin clave): entonces no se reutiliza.
     */
    public function __construct(public Money $total, public string $cartHash, public ?string $fingerprint = null)
    {
    }
}
