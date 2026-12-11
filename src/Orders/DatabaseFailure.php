<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Falló una operación de base de datos. El mensaje no incluye la consulta ni sus valores. */
final class DatabaseFailure extends \RuntimeException
{
}
