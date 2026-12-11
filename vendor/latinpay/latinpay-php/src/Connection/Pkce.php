<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Connection;

use LTPPaymentsVendor\LatinPay\Support\Base64Url;
/**
 * PKCE de la conexión (RFC 7636, solo `S256`; spec/behavior/08-conexion.md, §2) y el `state` de la redirección.
 *
 * El `code_verifier` y el `state` se generan con `random_bytes` (generador criptográfico del sistema): 32 bytes en base64url
 * sin relleno, 43 caracteres de `[A-Za-z0-9-_]`. El `code_verifier` es secreto: vive en la sesión del administrador de la
 * tienda (hasta 30 minutos) y solo viaja en el canje. Vectores: `spec/vectors/connect.json`.
 */
final class Pkce
{
    public const METHOD = 'S256';
    /** RFC 7636 §4.1: de 43 a 128 caracteres sin reservar. `/D`: sin ella `$` acepta un salto de línea final. */
    private const VERIFIER_PATTERN = '/^[A-Za-z0-9\-._~]{43,128}$/D';
    /** spec/behavior/08, §2: de 16 a 128 caracteres sin reservar. */
    private const STATE_PATTERN = '/^[A-Za-z0-9\-._~]{16,128}$/D';
    private const RANDOM_BYTES = 32;
    /** Un `code_verifier` nuevo (43 caracteres). */
    public static function generateVerifier(): string
    {
        return Base64Url::encode(random_bytes(self::RANDOM_BYTES));
    }
    /** Un `state` nuevo (43 caracteres). */
    public static function generateState(): string
    {
        return Base64Url::encode(random_bytes(self::RANDOM_BYTES));
    }
    /** `BASE64URL(SHA-256(ASCII(code_verifier)))`, sin relleno: siempre 43 caracteres. No valida el `code_verifier`. */
    public static function challenge(
        #[\SensitiveParameter]
        string $codeVerifier
    ): string
    {
        return Base64Url::encode(hash('sha256', $codeVerifier, \true));
    }
    public static function isValidVerifier(
        #[\SensitiveParameter]
        string $codeVerifier
    ): bool
    {
        return preg_match(self::VERIFIER_PATTERN, $codeVerifier) === 1;
    }
    public static function isValidState(string $state): bool
    {
        return preg_match(self::STATE_PATTERN, $state) === 1;
    }
    /** Compara el `state` recibido con el generado en tiempo constante (`hash_equals`), como exige el §2. */
    public static function stateMatches(string $expected, string $received): bool
    {
        return $expected !== '' && hash_equals($expected, $received);
    }
}
