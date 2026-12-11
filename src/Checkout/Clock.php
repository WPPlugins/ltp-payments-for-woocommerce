<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/**
 * El reloj, inyectable para probar la vigencia sin esperar. Es el mismo contrato que {@see \LTPPayments\WooCommerce\Connection\Clock}
 * (que Orders y Webhooks también necesitan y no pueden importar de `Checkout`): un reloj de Checkout sirve en todas partes.
 */
interface Clock extends \LTPPayments\WooCommerce\Connection\Clock
{
}
