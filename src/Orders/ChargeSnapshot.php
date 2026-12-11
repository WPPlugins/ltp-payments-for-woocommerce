<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Money\Money;
/** Lo que se guarda de un cobro en `ltp_payments_charges` y que las decisiones necesitan (no incluye el cuerpo enviado). */
final readonly class ChargeSnapshot
{
    public function __construct(public \LTPPayments\WooCommerce\Orders\ChargeState $state, public Money $amount, public \DateTimeImmutable $expiresAt)
    {
    }
}
