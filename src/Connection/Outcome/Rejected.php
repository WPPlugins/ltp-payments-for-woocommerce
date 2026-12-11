<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection\Outcome;

use LTPPayments\WooCommerce\Connection\ChargeOutcome;
/** Core rechazó datos concretos: errores por campo, para mostrarlos en el checkout. */
final readonly class Rejected implements ChargeOutcome
{
    /** Mensaje que se usa cuando a un campo faltante no le acompaña ningún texto. */
    public const MISSING = 'missing';
    /**
     * @param array<string, list<string>> $fields Campo → mensajes de Core. Si solo faltaba el campo, el mensaje es {@see self::MISSING}.
     * @param string $message La descripción general de Core (solo para el registro).
     */
    public function __construct(public array $fields, public string $message = '')
    {
    }
}
