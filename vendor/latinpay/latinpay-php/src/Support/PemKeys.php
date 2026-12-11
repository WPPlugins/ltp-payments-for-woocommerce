<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Support;

use LTPPaymentsVendor\LatinPay\Errors\InvalidKeyError;
/**
 * Conversión de llaves Ed25519 en PEM al formato crudo que entiende libsodium (spec/behavior/01, «Cómo se lee la llave»).
 *
 * libsodium NO lee PEM:
 *  - Una privada PKCS#8 de Ed25519 es v1 (48 bytes en DER, lo que produce `openssl genpkey`) o v2 (83 bytes, RFC 8410, con
 *    la llave pública adjunta). En AMBAS la SEMILLA de 32 bytes está en los bytes 16 a 48; con v2 los últimos 32 son la
 *    llave pública, no la semilla. Con `sodium_crypto_sign_seed_keypair($semilla)` se obtiene la clave secreta de 64 bytes.
 *  - Una pública SPKI mide 44 bytes: una cabecera fija de 12 bytes (`302a300506032b6570032100`) y los 32 bytes de la llave.
 *
 * No hay un parser DER: se exige una longitud y un prefijo exactos. Todo lo demás se rechaza con {@see InvalidKeyError}, con
 * un mensaje fijo que nunca reproduce la entrada. El orden de las comprobaciones es el de `spec/vectors/keys.json`.
 *
 * Dueño: Auth/RequestSigner y Webhooks comparten esto. Hito M1.
 */
final class PemKeys
{
    /** SEQUENCE { INTEGER 0, AlgorithmIdentifier { 1.3.101.112 }, OCTET STRING { OCTET STRING (32) } } */
    private const PKCS8_V1_PREFIX = "0.\x02\x01\x000\x05\x06\x03+ep\x04\"\x04 ";
    /** Igual, con versión 1 y la llave pública adjunta (RFC 8410). */
    private const PKCS8_V2_PREFIX = "0Q\x02\x01\x010\x05\x06\x03+ep\x04\"\x04 ";
    /** Lo que sigue a la semilla en v2: `[1] IMPLICIT BIT STRING` de 33 bytes (0 bits sin usar + la pública). */
    private const V2_PUBLIC_MARKER = "\x81!\x00";
    /** SEQUENCE { AlgorithmIdentifier { 1.3.101.112 }, BIT STRING (33) } */
    private const SPKI_PREFIX = "0*0\x05\x06\x03+ep\x03!\x00";
    private const PKCS8_V1_LENGTH = 48;
    private const PKCS8_V2_LENGTH = 83;
    private const SPKI_LENGTH = 44;
    private const SEED_OFFSET = 16;
    private const KEY_LENGTH = 32;
    private const MESSAGES = [InvalidKeyError::REASON_MALFORMED_PEM => 'La llave no es un único bloque PEM válido: debe ir entre «-----BEGIN …-----» ' . 'y «-----END …-----» sin otro texto alrededor.', InvalidKeyError::REASON_WRONG_LABEL => 'La llave no tiene la cabecera esperada: la privada es «PRIVATE KEY» (PKCS#8) ' . 'y la pública «PUBLIC KEY» (SPKI).', InvalidKeyError::REASON_ENCRYPTED => 'La llave privada está cifrada con contraseña; LatinPay necesita la llave PKCS#8 sin cifrar.', InvalidKeyError::REASON_INVALID_BASE64 => 'El cuerpo de la llave no es base64 válido.', InvalidKeyError::REASON_WRONG_LENGTH => 'La llave no tiene el tamaño de una llave Ed25519 en formato PKCS#8 o SPKI.', InvalidKeyError::REASON_NOT_ED25519 => 'La llave no es Ed25519: LatinPay solo acepta llaves Ed25519.', InvalidKeyError::REASON_INCONSISTENT_KEY => 'La llave privada es incoherente: la llave pública que trae adjunta no corresponde a su semilla.'];
    /**
     * Clave secreta de 64 bytes (formato libsodium) a partir de un PEM PKCS#8 de Ed25519.
     *
     * @return non-empty-string
     * @throws InvalidKeyError
     */
    public static function secretKeyFromPkcs8(
        #[\SensitiveParameter]
        string $pem
    ): string
    {
        $der = self::decodePem($pem, 'PRIVATE KEY');
        $seed = '';
        $keyPair = '';
        try {
            $length = strlen($der);
            if ($length !== self::PKCS8_V1_LENGTH && $length !== self::PKCS8_V2_LENGTH) {
                throw self::error(InvalidKeyError::REASON_WRONG_LENGTH);
            }
            $isV2 = $length === self::PKCS8_V2_LENGTH;
            if (!str_starts_with($der, $isV2 ? self::PKCS8_V2_PREFIX : self::PKCS8_V1_PREFIX)) {
                throw self::error(InvalidKeyError::REASON_NOT_ED25519);
            }
            $seed = substr($der, self::SEED_OFFSET, self::KEY_LENGTH);
            if (strlen($seed) !== self::KEY_LENGTH) {
                throw self::error(InvalidKeyError::REASON_WRONG_LENGTH);
                // defensa: la longitud ya se comprobó arriba
            }
            $keyPair = sodium_crypto_sign_seed_keypair($seed);
            if ($isV2) {
                $attached = substr($der, self::SEED_OFFSET + self::KEY_LENGTH);
                $expected = self::V2_PUBLIC_MARKER . sodium_crypto_sign_publickey($keyPair);
                if (!hash_equals($expected, $attached)) {
                    throw self::error(InvalidKeyError::REASON_INCONSISTENT_KEY);
                }
            }
            return sodium_crypto_sign_secretkey($keyPair);
        } finally {
            sodium_memzero($der);
            sodium_memzero($seed);
            sodium_memzero($keyPair);
        }
    }
    /**
     * Llave pública de 32 bytes a partir de un PEM SPKI de Ed25519.
     *
     * @return non-empty-string
     * @throws InvalidKeyError
     */
    public static function publicKeyFromSpki(string $pem): string
    {
        $der = self::decodePem($pem, 'PUBLIC KEY');
        if (strlen($der) !== self::SPKI_LENGTH) {
            throw self::error(InvalidKeyError::REASON_WRONG_LENGTH);
        }
        if (!str_starts_with($der, self::SPKI_PREFIX)) {
            throw self::error(InvalidKeyError::REASON_NOT_ED25519);
        }
        $key = substr($der, strlen(self::SPKI_PREFIX));
        if (strlen($key) !== self::KEY_LENGTH) {
            throw self::error(InvalidKeyError::REASON_WRONG_LENGTH);
            // defensa: la longitud ya se comprobó arriba
        }
        return $key;
    }
    /**
     * Los bytes DER de un único bloque PEM con la cabecera `$label`. Tolera el espacio en blanco (saltos `\n` o `\r\n`,
     * espacios, un cuerpo sin saltos); rechaza cualquier otro texto fuera del bloque y más de un bloque.
     */
    private static function decodePem(
        #[\SensitiveParameter]
        string $pem,
        string $label
    ): string
    {
        if (str_contains($pem, '-----BEGIN ENCRYPTED PRIVATE KEY-----')) {
            throw self::error(InvalidKeyError::REASON_ENCRYPTED);
        }
        $text = trim($pem);
        $found = preg_match('/\A-----BEGIN ([A-Z ]+)-----(.*?)-----END ([A-Z ]+)-----\z/s', $text, $parts);
        if ($found !== 1 || $parts[1] !== $parts[3] || substr_count($text, '-----BEGIN') !== 1 || substr_count($text, '-----END') !== 1) {
            throw self::error(InvalidKeyError::REASON_MALFORMED_PEM);
        }
        if ($parts[1] !== $label) {
            throw self::error(InvalidKeyError::REASON_WRONG_LABEL);
        }
        $body = preg_replace('/\s+/', '', $parts[2]);
        $der = $body === null ? \false : base64_decode($body, \true);
        if ($der === \false || $der === '') {
            throw self::error(InvalidKeyError::REASON_INVALID_BASE64);
        }
        return $der;
    }
    private static function error(string $reason): InvalidKeyError
    {
        return new InvalidKeyError(self::MESSAGES[$reason], $reason);
    }
}
