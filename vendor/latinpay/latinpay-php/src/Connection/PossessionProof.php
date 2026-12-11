<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Connection;

use LTPPaymentsVendor\LatinPay\Authentication\SigningKey;
use LTPPaymentsVendor\LatinPay\Support\Base64Url;
/**
 * La prueba de posesión `LP-CONNECT-ED25519-V1` (spec/behavior/08-conexion.md, §3): ata la llave nueva al código de
 * autorización. Vectores: los casos `proof` de `spec/vectors/connect.json`.
 *
 * Texto firmado, 5 líneas unidas por `\n`, sin salto final: el prefijo, el SHA-256 (hex en minúscula) del `code`, el SHA-256
 * de la pública cruda (32 bytes), el `site_url` y la hora (segundos Unix). Firma Ed25519 pura con la privada NUEVA.
 */
final readonly class PossessionProof
{
    public const PREFIX = 'LP-CONNECT-ED25519-V1';
    private function __construct(
        /** La pública cruda (32 bytes) en base64url sin relleno: 43 caracteres. */
        public string $publicKey,
        public int $timestamp,
        /** La firma (64 bytes) en base64url sin relleno: 86 caracteres. */
        public string $proof,
        public string $signedText
    )
    {
    }
    /**
     * @throws \LatinPay\Errors\SigningError si la llave no puede firmar.
     * @throws \LatinPay\Errors\InvalidKeyError si la llave no es Ed25519 válida.
     */
    public static function create(
        SigningKey $key,
        string $publicKeyRaw,
        #[\SensitiveParameter]
        string $code,
        string $siteUrl,
        int $timestamp
    ): self
    {
        $text = self::signedText($code, $publicKeyRaw, $siteUrl, $timestamp);
        return new self(Base64Url::encode($publicKeyRaw), $timestamp, Base64Url::encode($key->sign($text)), $text);
    }
    public static function signedText(
        #[\SensitiveParameter]
        string $code,
        string $publicKeyRaw,
        string $siteUrl,
        int $timestamp
    ): string
    {
        return implode("\n", [self::PREFIX, hash('sha256', $code), hash('sha256', $publicKeyRaw), $siteUrl, (string) $timestamp]);
    }
    /** La huella de una pública cruda como la muestra el Portal: `SHA256:` + base64 (estándar) sin relleno de su SHA-256. */
    public static function fingerprint(string $publicKeyRaw): string
    {
        return 'SHA256:' . rtrim(base64_encode(hash('sha256', $publicKeyRaw, \true)), '=');
    }
}
