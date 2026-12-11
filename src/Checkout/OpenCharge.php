<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use LTPPayments\WooCommerce\Orders\ChargeSnapshot;
/** El cobro abierto de un cliente, tal como lo encuentra el checkout: de qué pedido es, su estado local y el carrito con que se creó. */
final readonly class OpenCharge
{
    /**
     * @param string $orderId ID interno del pedido al que pertenece el cobro.
     * @param string $cartHash El `cart_hash` guardado al crear el cobro (contenido y total del carrito).
     * @param string|null $fingerprint La huella HMAC guardada al crear el cobro (pagador, monto, moneda y direcciones);
     *                                 `null` si no se guardó o ya se borró.
     */
    public function __construct(public string $orderId, public ChargeSnapshot $charge, public string $cartHash, public ?string $fingerprint = null)
    {
    }
}
