<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * La llave privada guardada no se puede usar. El mensaje es fijo y NUNCA contiene material de la llave.
 *
 * El SDK la envuelve en `SigningError` si ocurre al firmar; antes de llegar ahí, {@see ConnectSource} ya lo detecta y
 * pasa el estado a «reconectar» en lugar de fallar en silencio (FL15).
 */
final class KeyUnavailable extends \RuntimeException
{
    /** No hay llave guardada. */
    public const MISSING = 'missing';
    /** No hay con qué cifrar o descifrar (ninguna constante, variable de entorno ni salts). */
    public const NO_ENCRYPTION_KEY = 'no_encryption_key';
    /** Lo guardado no tiene el formato esperado. */
    public const MALFORMED = 'malformed';
    /** La llave de cifrado cambió (otras salts u otra constante) o el dato se alteró. */
    public const CANNOT_DECRYPT = 'cannot_decrypt';
    public function __construct(public readonly string $reason)
    {
        parent::__construct('La llave privada guardada no se puede usar (' . $reason . ').');
    }
}
