<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * Marca lo que la cáscara deja pendiente. Cuando se implementa una pieza, desaparece su `throw`.
 *
 * Las pruebas de conformidad convierten esta excepción en «incompleta» (no en fallo), así el CI sigue en verde mientras
 * se avanza por los hitos de spec/behavior/07-hitos.md.
 */
final class NotImplementedYet extends \LogicException
{
    public function __construct(public readonly string $milestone, string $what)
    {
        parent::__construct(sprintf('Pendiente (%s): %s', $milestone, $what));
    }
}
