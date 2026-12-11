<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Un pedido de cobro mal armado o un cuerpo guardado que ya no se puede leer. Es un error de programación o de datos. */
final class InvalidChargeRequest extends \InvalidArgumentException
{
}
