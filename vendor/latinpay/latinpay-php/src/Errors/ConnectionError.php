<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * La conexión de una tienda («Conectar con LatinPay», spec/behavior/08-conexion.md) no terminó: el Portal rechazó el canje
 * con un `error` de la tabla del §4, o el comerciante rechazó la autorización (`access_denied`).
 *
 * Salvo {@see SlowDownError}, el código de autorización ya no sirve: hay que empezar de nuevo desde el paso 1 (un código que
 * llegó a validarse queda consumido aunque fallen los pasos siguientes).
 *
 * `$error` es el código OAuth tal cual (`invalid_grant`, …); `$description` es el `error_description` del Portal, solo para
 * registros: no se muestra al comerciante ni se usa para decidir. `$httpStatus` es `null` en los errores de la redirección.
 */
abstract class ConnectionError extends LatinPayError
{
    public function __construct(string $message, public readonly string $error, public readonly ?int $httpStatus = null, public readonly ?string $description = null)
    {
        parent::__construct($message);
    }
}
