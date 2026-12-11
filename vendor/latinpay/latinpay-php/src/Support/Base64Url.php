<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Support;

/**
 * Base64 «url-safe» SIN relleno: alfabeto `A-Z a-z 0-9 - _` y nunca `=`. Es el formato de las firmas (86 caracteres
 * para 64 bytes) y de los nonces. La API rechaza base64 estándar o con relleno.
 */
final class Base64Url
{
    public static function encode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
    /**
     * Decodifica de forma estricta: rechaza relleno, caracteres de base64 estándar y longitudes imposibles.
     *
     * @throws \InvalidArgumentException si el texto no es base64url sin relleno válido.
     */
    public static function decode(string $text): string
    {
        if ($text === '') {
            return '';
        }
        // `/D`: sin ella `$` también acepta un salto de línea final.
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $text) !== 1 || strlen($text) % 4 === 1) {
            throw new \InvalidArgumentException('No es base64url sin relleno válido.');
        }
        $standard = strtr($text, '-_', '+/');
        $standard .= str_repeat('=', (4 - strlen($standard) % 4) % 4);
        $binary = base64_decode($standard, \true);
        if ($binary === \false) {
            throw new \InvalidArgumentException('No es base64url sin relleno válido.');
        }
        return $binary;
    }
}
