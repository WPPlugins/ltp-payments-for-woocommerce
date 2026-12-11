<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * El esquema de las tablas de UNA funcionalidad. Cada funcionalidad es dueña de sus tablas (diseño §5); el
 * {@see SchemaManager} solo las instala, actualiza y borra.
 */
interface Schema
{
    /** Un nombre corto y estable, por ejemplo `charges`. */
    public function key(): string;
    /** Sube con cada cambio del esquema de esta funcionalidad (dispara la actualización con `dbDelta`). */
    public function version(): int;
    /**
     * Las sentencias `CREATE TABLE` en el formato de `dbDelta` (dos espacios tras `PRIMARY KEY`, un campo por línea,
     * `KEY` y no `INDEX`).
     *
     * @return list<string>
     */
    public function statements(\LTPPayments\WooCommerce\Orders\Database $database): array;
    /**
     * Los nombres de las tablas, con prefijo (para borrarlas).
     *
     * @return list<string>
     */
    public function tables(\LTPPayments\WooCommerce\Orders\Database $database): array;
}
