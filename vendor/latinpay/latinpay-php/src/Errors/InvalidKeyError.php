<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * La llave Ed25519 no se puede leer o no es válida (spec/behavior/01, «Cómo se lee la llave», y 02, «Errores locales»).
 *
 * `reason` dice por qué, para probar con precisión y para que un plugin pueda orientar al comerciante. El mensaje es fijo
 * y NUNCA contiene la llave ni un fragmento del texto que se leyó.
 */
final class InvalidKeyError extends ConfigurationError
{
    /** No es un único bloque PEM (vacío, texto alrededor, dos bloques, apertura y cierre distintos). */
    public const REASON_MALFORMED_PEM = 'malformed_pem';
    /** La cabecera no es la esperada: una pública donde se pide la privada, `RSA PRIVATE KEY`… */
    public const REASON_WRONG_LABEL = 'wrong_label';
    /** La llave privada está cifrada con contraseña (`ENCRYPTED PRIVATE KEY`). */
    public const REASON_ENCRYPTED = 'encrypted';
    public const REASON_INVALID_BASE64 = 'invalid_base64';
    public const REASON_WRONG_LENGTH = 'wrong_length';
    /** El identificador de algoritmo no es el de Ed25519 (RSA, EC, X25519…). */
    public const REASON_NOT_ED25519 = 'not_ed25519';
    /** PKCS#8 v2 cuya llave pública adjunta no corresponde a la semilla, o cuyo marcador está alterado. */
    public const REASON_INCONSISTENT_KEY = 'inconsistent_key';
    public function __construct(string $message, public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
