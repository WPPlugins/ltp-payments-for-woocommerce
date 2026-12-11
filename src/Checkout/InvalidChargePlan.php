<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/** No se puede armar el plan de un cobro, o el plan guardado ya no se puede leer. */
final class InvalidChargePlan extends \InvalidArgumentException
{
}
