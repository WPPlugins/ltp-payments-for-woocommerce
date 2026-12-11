<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** Fallo local al generar un par Ed25519. El mensaje nunca contiene material de la llave. */
final class KeyGenerationError extends LatinPayError
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('No se pudo generar el par de llaves Ed25519.', 0, $previous);
    }
}
