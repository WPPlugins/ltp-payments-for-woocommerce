<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * Modo de exigencia del documento del pagador al crear un cobro.
 *
 * @internal Solo para los plugins de LatinPay; no es API pública del SDK.
 */
enum PayerDocumentMode : string
{
    case Required = 'required';
    case Optional = 'optional';
    case RequiredAbove = 'required_above';
}
