<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/** Cómo Core construye el código de una cuenta por cobrar (tipo "02"). */
enum LookupCodeStrategy : string
{
    /** Carné de Extranjería: requiere lookup_code_prefix y se envía sin lookup_code explícito. */
    case PayerDocument = 'payer_document';
}
