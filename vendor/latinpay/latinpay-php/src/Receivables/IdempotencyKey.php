<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * La `Idempotency-Key` de `POST /api/v1/receivables`: de 1 a 128 caracteres visibles, sin espacios. Con la misma clave y
 * el mismo cuerpo la API devuelve el cobro ya creado; con la misma clave y otro cuerpo responde `10`.
 *
 * Si quien llama no da clave, el SDK genera una por llamada y SIEMPRE la envía; si la llamada falla, el error la devuelve
 * (`LatinPayError::idempotencyKey()`) para que el integrador repita con la misma (spec/behavior/04-idempotencia-y-resultado-incierto.md).
 * Esa clave generada solo protege el reintento de ESA llamada: entre llamadas distintas o tras reiniciar el proceso, la clave
 * debe darla el integrador (por ejemplo, derivada del número de pedido).
 */
final class IdempotencyKey
{
    /** Un UUID v4. */
    public static function generate(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0xf | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
        $hex = bin2hex($bytes);
        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
    }
    public static function isValid(string $key): bool
    {
        // `/D`: sin ella `$` también acepta un salto de línea final, que llegaría a la cabecera HTTP.
        return preg_match('/^[\x21-\x7E]{1,128}$/D', $key) === 1;
    }
}
