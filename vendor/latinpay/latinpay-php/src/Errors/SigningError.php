<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * No se pudo firmar la petición: el firmador ({@see \LatinPay\Authentication\SigningKey}) falló, devolvió algo que no es una
 * firma Ed25519 de 64 bytes, o el `KeyStore` no pudo entregar la llave (spec/behavior/02, «Errores locales»).
 *
 * Se lanza ANTES de enviar nada: nunca es un resultado incierto. En `createReceivable` lleva la `Idempotency-Key` de la llamada. El mensaje es fijo y nunca
 * contiene la llave; la causa original, si la hay, va encadenada en `getPrevious()`.
 *
 * No cuelga de {@see ConfigurationError}: es un fallo en ejecución (por ejemplo, un servicio de claves caído), no una
 * configuración errónea.
 */
final class SigningError extends LatinPayError
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
