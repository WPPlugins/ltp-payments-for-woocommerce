<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/** Tipo de documento del pagador. Va siempre junto con el número de documento. */
enum DocumentType : int
{
    /** DNI: 8 dígitos. */
    case Dni = 1;
    /** RUC: 11 dígitos que empiezan por 10 o 20. */
    case Ruc = 6;
    /** Carné de Extranjería: de 6 a 20 letras o números. */
    case CarneExtranjeria = 4;
}
