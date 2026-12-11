<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Modo de exigencia del documento del pagador al crear un cobro (refleja {@see \LatinPay\Receivables\PayerDocumentMode}). */
enum PayerDocumentMode : string
{
    case Required = 'required';
    case Optional = 'optional';
    case RequiredAbove = 'required_above';
}
