<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
/**
 * Lo que entra a la firma de una petición: los siete datos del texto canónico (spec/behavior/01-firma-de-peticiones.md).
 *
 * `$path` es la ruta TAL CUAL viaja (con su query, sin el host). `$body` son los bytes exactos que se enviarán.
 *
 * Es SIEMPRE válido por construcción: un salto de línea dentro de cualquier línea cambia la estructura del texto firmado, y un
 * carácter de control en una cabecera es una inyección. Los mensajes nombran el campo y nunca reproducen su valor.
 */
final readonly class SignatureInput
{
    /** Sin espacios ni caracteres de control. `/D`: sin ella `$` aceptaría un salto de línea final. */
    public const CLIENT_ID_PATTERN = '/^[\x21-\x7E]+$/D';
    private const NONCE_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/D';
    private const METHOD_PATTERN = '/^[A-Za-z]+$/D';
    private const PATH_PATTERN = '/^\/[\x21-\x7E]*$/D';
    /**
     * @throws InvalidConfigError si algún campo no cumple el spec.
     */
    public function __construct(public string $clientId, public int $timestamp, public string $nonce, public string $method, public string $path, public string $body)
    {
        self::ensure(preg_match(self::CLIENT_ID_PATTERN, $clientId) === 1, 'clientId', 'no puede estar vacío ni llevar espacios o caracteres de control');
        self::ensure($timestamp > 0, 'timestamp', 'debe ser la hora UNIX en segundos, mayor que cero');
        self::ensure(preg_match(self::NONCE_PATTERN, $nonce) === 1, 'nonce', 'debe tener de 16 a 64 caracteres A-Z a-z 0-9 _ -');
        self::ensure($this->hasValidMethod(), 'method', 'debe ser solo letras');
        self::ensure(preg_match(self::PATH_PATTERN, $path) === 1, 'path', 'debe empezar por «/» y no llevar espacios ni caracteres de control');
    }
    private function hasValidMethod(): bool
    {
        return preg_match(self::METHOD_PATTERN, $this->method) === 1;
    }
    private static function ensure(bool $valid, string $field, string $rule): void
    {
        if (!$valid) {
            throw new InvalidConfigError(sprintf('El campo «%s» de la firma no es válido: %s.', $field, $rule));
        }
    }
}
