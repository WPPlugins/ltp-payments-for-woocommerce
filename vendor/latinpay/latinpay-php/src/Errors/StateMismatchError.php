<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * El `state` que volvió en la redirección no es el que generó la tienda, o falta (spec/behavior/08, §2). Puede ser un intento
 * de falsificar la petición: el código **no** se canjea. Hay que empezar la conexión de nuevo.
 */
final class StateMismatchError extends LatinPayError
{
    public function __construct()
    {
        parent::__construct('El state de la redirección no coincide con el que generó la tienda: no se canjea el código.');
    }
}
