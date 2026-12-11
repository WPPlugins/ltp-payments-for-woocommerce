<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Http;

/**
 * El transporte no pudo completar la petición: tiempo agotado o corte de conexión. Es una señal INTERNA entre el
 * {@see Transport} y el SDK; el integrador nunca la ve: el SDK la convierte en {@see \LatinPay\Errors\UncertainResultError}.
 */
final class TransportFailure extends \RuntimeException
{
    public function __construct(public readonly TransportFailureReason $reason, string $message = '', ?\Throwable $previous = null)
    {
        parent::__construct($message !== '' ? $message : $reason->value, 0, $previous);
    }
}
