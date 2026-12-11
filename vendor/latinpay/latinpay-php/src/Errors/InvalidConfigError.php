<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * Un valor de configuración imposible: `clientId` vacío, `baseUrl` que no es http(s), tiempo de espera fuera de
 * rango o una cabecera extra que pisa una del SDK. Es propio de cada lenguaje (el spec no lo define), pero comparte familia con
 * {@see InvalidKeyError}.
 */
final class InvalidConfigError extends ConfigurationError
{
}
