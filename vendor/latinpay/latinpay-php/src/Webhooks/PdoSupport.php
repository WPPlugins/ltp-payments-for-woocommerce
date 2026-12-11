<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
/**
 * Lo común de {@see PdoNonceStore} y {@see PdoEventStore}: validar el `PDO` y el nombre de la tabla.
 *
 * @internal
 */
final class PdoSupport
{
    private const DRIVERS = ['sqlite', 'mysql', 'pgsql'];
    /**
     * Valida y devuelve el nombre del driver (`sqlite`, `mysql` o `pgsql`).
     *
     * @throws InvalidConfigError
     */
    public static function check(\PDO $pdo, string $table): string
    {
        // Corto a propósito: el índice se llama `<tabla>_<columna>` y MySQL limita los identificadores a 64 caracteres.
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,49}$/D', $table) !== 1) {
            throw new InvalidConfigError('El nombre de la tabla debe ser un identificador SQL simple de hasta 50 caracteres.');
        }
        if ($pdo->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw new InvalidConfigError('El PDO debe usar PDO::ERRMODE_EXCEPTION: sin él, un fallo de la base de datos ' . 'pasaría como un aviso nuevo.');
        }
        $driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, self::DRIVERS, \true)) {
            throw new InvalidConfigError(sprintf('Driver PDO no soportado («%s»): usa SQLite, MySQL, PostgreSQL o tu almacén.', $driver));
        }
        return $driver;
    }
    /**
     * Inserta la fila si no existe y dice si LA INSERTÓ ESTA LLAMADA. La clave única decide la carrera entre dos procesos.
     *
     * Sin excepción por duplicado: en PostgreSQL, un error dentro de una transacción de quien integra la dejaría abortada.
     *
     * @param list<string|int> $values
     */
    public static function insertIfAbsent(\PDO $pdo, string $driver, string $table, string $columns, array $values, string $conflictTarget): bool
    {
        $marks = implode(', ', array_fill(0, count($values), '?'));
        $sql = $driver === 'mysql' ? "INSERT IGNORE INTO {$table} ({$columns}) VALUES ({$marks})" : "INSERT INTO {$table} ({$columns}) VALUES ({$marks}) ON CONFLICT ({$conflictTarget}) DO NOTHING";
        $statement = $pdo->prepare($sql);
        $statement->execute($values);
        return $statement->rowCount() === 1;
    }
    /**
     * @param list<string> $columnDefinitions
     * @return list<string>
     */
    public static function schema(string $driver, string $table, array $columnDefinitions, string $primaryKey, string $indexColumn): array
    {
        $columns = implode(', ', $columnDefinitions);
        if ($driver === 'mysql') {
            $key = "PRIMARY KEY ({$primaryKey}), KEY {$table}_{$indexColumn} ({$indexColumn})";
            return ["CREATE TABLE IF NOT EXISTS {$table} ({$columns}, {$key}) ENGINE=InnoDB"];
        }
        return ["CREATE TABLE IF NOT EXISTS {$table} ({$columns}, PRIMARY KEY ({$primaryKey}))", "CREATE INDEX IF NOT EXISTS {$table}_{$indexColumn} ON {$table} ({$indexColumn})"];
    }
}
