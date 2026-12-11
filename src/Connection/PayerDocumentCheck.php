<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Resultado de validar el documento del pagador contra una {@see PayerDocumentPolicy}. */
enum PayerDocumentCheck : string
{
    case Ok = 'ok';
    case Missing = 'missing';
    case Incomplete = 'incomplete';
}
