<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * El puerto de base de datos del plugin: TODO acceso a las tablas propias pasa por aquí (diseño §5, WC6). Los
 * almacenes y repositorios se escriben contra esta interfaz y se prueban sin WordPress; {@see WpdbDatabase} es el
 * adaptador fino sobre `$wpdb`, con consultas preparadas.
 *
 * Vive en `Orders` (y no en una carpeta aparte) porque `Webhooks` ya depende de `Orders` y el mapa de dependencias de §3
 * no se amplía.
 *
 * Los marcadores son los de `$wpdb->prepare`: `%s` (texto) y `%d` (entero). Los nombres de tabla se obtienen de
 * {@see self::table()} y se escriben en la consulta; NUNCA se arman con datos de una petición. SQL portable: sin nada que no
 * entienda MySQL/MariaDB y SQLite (la base de las pruebas).
 */
interface Database
{
    /** El nombre de una tabla propia con el prefijo del sitio actual, por ejemplo `wp_ltp_payments_charges`. */
    public function table(string $name): string;
    /**
     * Ejecuta un `INSERT`, `UPDATE` o `DELETE` preparado.
     *
     * @param list<string|int> $params
     * @return int Filas afectadas.
     * @throws DatabaseFailure
     */
    public function execute(string $sql, array $params = []): int;
    /**
     * Inserta una fila; si choca con un índice único NO falla y no inserta nada. Es la base de los cerrojos y de los
     * almacenes atómicos.
     *
     * @param array<string, string|int|null> $row Columna → valor (`null` se guarda como NULL).
     * @return int 1 si insertó, 0 si ya existía una fila con esa clave única.
     * @throws DatabaseFailure
     */
    public function insertIgnore(string $table, array $row): int;
    /**
     * Ejecuta un `SELECT` preparado.
     *
     * @param list<string|int> $params
     * @return list<array<string, string|null>>
     * @throws DatabaseFailure
     */
    public function fetchAll(string $sql, array $params = []): array;
    /**
     * Crea o actualiza tablas a partir de sentencias `CREATE TABLE` en el formato de `dbDelta`.
     *
     * @param list<string> $statements
     * @throws DatabaseFailure
     */
    public function applySchema(array $statements): void;
    /** @throws DatabaseFailure */
    public function dropTable(string $table): void;
    /** El juego de caracteres y la colación de WordPress para el `CREATE TABLE`. */
    public function charsetCollate(): string;
}
