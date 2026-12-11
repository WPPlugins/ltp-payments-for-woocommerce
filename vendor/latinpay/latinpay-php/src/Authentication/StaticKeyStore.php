<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

/**
 * Una llave que ya está en memoria. Es lo más simple y sirve para pruebas; en producción conviene un {@see KeyStore}
 * que la lea de un secreto.
 *
 * La llave vive dentro de un `\Closure`, no en una propiedad: así `var_export`, `print_r`, `var_dump` y `json_encode` del
 * objeto no la muestran, y `serialize` lanza. Cierra los accidentes comunes (un volcado descuidado en un registro); NO es una
 * barrera contra quien la busca a propósito (un `(array)` seguido de un volcado, o la reflexión): ningún mecanismo de PHP
 * garantiza ocultar un secreto en memoria.
 */
final class StaticKeyStore implements KeyStore
{
    private readonly \Closure $reader;
    public function __construct(
        #[\SensitiveParameter]
        string $pem
    )
    {
        $this->reader = static fn(): string => $pem;
    }
    public function privateKeyPem(): string
    {
        return ($this->reader)();
    }
    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['pem' => '***'];
    }
    /** @return never */
    public function __serialize(): array
    {
        throw new \LogicException('Un StaticKeyStore no se puede serializar: contiene una llave privada.');
    }
}
