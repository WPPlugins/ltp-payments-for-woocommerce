<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * Raíz de todos los errores que lanza el SDK: atrapa esta clase para atrapar cualquiera.
 *
 * Tres familias (ver spec/behavior/02-respuestas-y-errores.md):
 *  - {@see ApiError} y sus subtipos: la API respondió con un código de negocio distinto de éxito.
 *  - {@see UncertainResultError}: no se sabe si la operación se procesó.
 *  - {@see UnexpectedResponseError}: la respuesta no se entiende; es un error de programación, repetir la llamada no lo arregla.
 *
 * El SDK NO reintenta: hace un solo intento y lanza el error (spec/behavior/04-idempotencia-y-resultado-incierto.md).
 */
abstract class LatinPayError extends \RuntimeException
{
    private ?string $idempotencyKey = null;
    /**
     * La `Idempotency-Key` de la llamada a `createReceivable` que lanzó este error: la que dio el integrador o, si no dio
     * ninguna, la que generó el SDK. Con ella se puede repetir la llamada sin duplicar el cobro (Core devuelve el ya creado).
     *
     * Es `null` en los errores de `getReceivable` (no usa clave), en `InvalidConfigError` (se lanza al construir el cliente) y
     * cuando el problema ES la clave que dio el integrador (por ejemplo, un salto de línea): esa no se pudo enviar.
     */
    final public function idempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }
    /**
     * Lo usa `LatinPayClient` para adjuntar la clave de la llamada. Solo asigna la primera vez y devuelve el mismo error.
     *
     * @internal
     */
    final public function attachIdempotencyKey(string $key): static
    {
        $this->idempotencyKey ??= $key;
        return $this;
    }
}
