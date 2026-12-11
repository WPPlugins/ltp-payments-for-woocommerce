<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Http;

/** Por qué falló el transporte. Los valores coinciden con `transport_failure` de spec/vectors. */
enum TransportFailureReason : string
{
    case Timeout = 'timeout';
    case ConnectionError = 'connection_error';
}
