<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * Resultado de validar el documento del pagador contra una {@see PayerDocumentPolicy}.
 *
 * @internal Solo para los plugins de LatinPay; no es API pública del SDK.
 */
enum PayerDocumentCheck : string
{
    case Ok = 'ok';
    case Missing = 'missing';
    case Incomplete = 'incomplete';
}
