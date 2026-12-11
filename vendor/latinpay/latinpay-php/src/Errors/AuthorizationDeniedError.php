<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `access_denied`: el comerciante rechazó la conexión en el Portal. Llega en la redirección (`?error=access_denied`), no del
 * canje, así que no hay código que canjear. Para conectar hay que empezar de nuevo.
 */
final class AuthorizationDeniedError extends ConnectionError
{
    public const ERROR = 'access_denied';
    public function __construct(?string $description = null)
    {
        parent::__construct('El comerciante rechazó la conexión en el Portal (access_denied).', self::ERROR, null, $description);
    }
}
