<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use LTPPayments\WooCommerce\Orders\ChargeState;
/** El resultado de {@see ChargeReuse}: qué hacer y, si el cobro anterior cambia de estado, a cuál. */
final readonly class ReuseDecision
{
    /**
     * @param string|null $reuseOrderId El pedido cuyo código se muestra de nuevo (solo con `Reuse`).
     * @param ChargeState|null $retirePreviousAs El estado al que pasa el cobro anterior (`Superseded` o `Expired`), o `null` si no cambia.
     */
    public function __construct(public \LTPPayments\WooCommerce\Checkout\ReuseAction $action, public \LTPPayments\WooCommerce\Checkout\ReuseReason $reason, public ?string $reuseOrderId = null, public ?ChargeState $retirePreviousAs = null)
    {
    }
}
