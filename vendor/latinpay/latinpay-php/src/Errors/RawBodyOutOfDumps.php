<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * Guarda el cuerpo en bruto de una respuesta FUERA del objeto del error, en un `WeakMap` estático: así no aparece en
 * `var_dump`, `print_r`, `var_export`, `json_encode`, `serialize` ni en un `(array)` del error, que es lo que suele volcar
 * un registrador. El cuerpo puede traer datos del pagador; se lee solo a propósito, con `rawBody()`.
 *
 * @internal
 */
trait RawBodyOutOfDumps
{
    /** @var \WeakMap<object, string>|null */
    private static ?\WeakMap $rawBodies = null;
    /**
     * El cuerpo en bruto de la respuesta, para diagnóstico, o `null`. No lo registres tal cual: puede traer datos personales
     * del pagador. Un error deserializado (`unserialize`) ya no lo tiene.
     */
    final public function rawBody(): ?string
    {
        return self::$rawBodies[$this] ?? null;
    }
    private function keepRawBody(?string $rawBody): void
    {
        if ($rawBody === null) {
            return;
        }
        self::$rawBodies ??= new \WeakMap();
        self::$rawBodies[$this] = $rawBody;
    }
}
