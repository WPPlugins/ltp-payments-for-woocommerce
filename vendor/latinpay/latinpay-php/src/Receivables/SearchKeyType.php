<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/** Clave de búsqueda del cliente para cuentas por cobrar (tipo "02"). Los valores se envían como texto. */
enum SearchKeyType : string
{
    case CustomerCode = '0';
    case Dni = '1';
    case Ruc = '2';
}
