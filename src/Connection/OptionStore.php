<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Un almacén de valores con nombre (las opciones de WordPress, detrás de una interfaz para probar sin WordPress).
 *
 * Lo usan la conexión (su registro y la llave cifrada) y el gestor de tablas (la versión del esquema). Nunca debe
 * guardarse aquí una llave en texto plano.
 */
interface OptionStore
{
    /** El valor guardado, o `null` si no existe. */
    public function get(string $name): mixed;
    public function set(string $name, mixed $value): void;
    public function delete(string $name): void;
}
