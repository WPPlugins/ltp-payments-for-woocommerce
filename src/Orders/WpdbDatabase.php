<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * {@see Database} sobre `$wpdb`. Adaptador fino: arma consultas PREPARADAS (`$wpdb->prepare`) y traduce los fallos a
 * {@see DatabaseFailure}. No tiene lógica de negocio.
 *
 * Los identificadores (tablas y columnas) se validan con una lista cerrada de caracteres antes de escribirse en la consulta,
 * porque `prepare` no los admite como marcadores.
 */
final class WpdbDatabase implements \LTPPayments\WooCommerce\Orders\Database
{
    public function table(string $name): string
    {
        // El prefijo cambia con `switch_to_blog()` en multisitio: se lee cada vez.
        return $this->wpdb()->prefix . $name;
    }
    public function execute(string $sql, array $params = []): int
    {
        $wpdb = $this->wpdb();
        // Tablas propias del plugin (sin API de WordPress que las cubra). La consulta llega PREPARADA: prepared() usa
        // $wpdb->prepare() con marcadores, e identificadores validados con assertIdentifier(). Sin caché a propósito: es el
        // registro de cobros y pagos, y cada lectura debe ver el último estado.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->query($this->prepared($sql, $params));
        if ($result === \false) {
            throw $this->failure();
        }
        return (int) $result;
    }
    public function insertIgnore(string $table, array $row): int
    {
        self::assertIdentifier($table);
        $columns = [];
        $placeholders = [];
        $values = [];
        foreach ($row as $column => $value) {
            self::assertIdentifier($column);
            $columns[] = $column;
            if ($value === null) {
                $placeholders[] = 'NULL';
            } elseif (is_int($value)) {
                $placeholders[] = '%d';
                $values[] = $value;
            } else {
                $placeholders[] = '%s';
                $values[] = $value;
            }
        }
        return $this->execute(sprintf('INSERT IGNORE INTO %s (%s) VALUES (%s)', $table, implode(', ', $columns), implode(', ', $placeholders)), $values);
    }
    public function fetchAll(string $sql, array $params = []): array
    {
        $wpdb = $this->wpdb();
        // Tablas propias del plugin (sin API de WordPress que las cubra). La consulta llega PREPARADA: prepared() usa
        // $wpdb->prepare() con marcadores, e identificadores validados con assertIdentifier(). Sin caché a propósito: es el
        // registro de cobros y pagos, y cada lectura debe ver el último estado.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results($this->prepared($sql, $params), \ARRAY_A);
        if (!is_array($rows)) {
            throw $this->failure();
        }
        $result = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $result[] = array_map(static fn(mixed $value): ?string => $value === null ? null : (string) $value, $row);
            }
        }
        return $result;
    }
    public function applySchema(array $statements): void
    {
        // VERIFICAR: `dbDelta()` vive en este archivo y no está cargado fuera del administrador (activación, WP-CLI, cron).
        require_once \ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach ($statements as $statement) {
            \dbDelta($statement);
        }
        if ($this->wpdb()->last_error !== '') {
            throw $this->failure();
        }
    }
    public function dropTable(string $table): void
    {
        self::assertIdentifier($table);
        $this->execute(sprintf('DROP TABLE IF EXISTS %s', $table));
    }
    public function charsetCollate(): string
    {
        return $this->wpdb()->get_charset_collate();
    }
    /** @param list<string|int> $params */
    private function prepared(string $sql, array $params): string
    {
        // `prepare` sin marcadores lanza un aviso: solo se llama si hay valores.
        return $params === [] ? $sql : (string) $this->wpdb()->prepare($sql, ...$params);
    }
    private function failure(): \LTPPayments\WooCommerce\Orders\DatabaseFailure
    {
        // Solo el texto del error de la base de datos, recortado; nunca la consulta ni los valores.
        return new \LTPPayments\WooCommerce\Orders\DatabaseFailure('Error de base de datos: ' . substr($this->wpdb()->last_error, 0, 200));
    }
    private static function assertIdentifier(string $identifier): void
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/D', $identifier) !== 1) {
            throw new \LTPPayments\WooCommerce\Orders\DatabaseFailure('Identificador de base de datos no válido.');
        }
    }
    private function wpdb(): \wpdb
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            throw new \LTPPayments\WooCommerce\Orders\DatabaseFailure('La base de datos de WordPress no está disponible.');
        }
        return $wpdb;
    }
}
