<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * Un código de negocio que este SDK no conoce. Conserva el código, el texto y el detalle para que el SDK siga siendo
 * compatible hacia adelante cuando la API añada códigos nuevos.
 */
final class UnknownCodeError extends ApiError
{
}
