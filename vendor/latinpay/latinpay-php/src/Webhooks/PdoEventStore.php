<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Support\Clock;
use LTPPaymentsVendor\LatinPay\Support\SystemClock;
use PDO;
/**
 * {@see EventStore} persistente sobre una base de datos (PDO): SQLite, MySQL o PostgreSQL. Es el que se usa en producción, donde
 * un almacén en memoria no deduplica nada (php-fpm descarta la memoria en cada petición).
 *
 * Recuerda los `X-LatinPay-Event-Id` ya procesados. El verificador solo CONSULTA (`has`); quien integra llama a
 * `markProcessed` DESPUÉS de procesar el evento con éxito: si su procesamiento falla, LatinPay sigue reintentando.
 *
 * Los eventos se recuerdan `$retentionSeconds` (por defecto 30 días: LatinPay reintenta unos 81 minutos, pero el comercio puede pedir
 * un reenvío después). Requisitos: un `\PDO` con `PDO::ERRMODE_EXCEPTION` y la tabla creada ({@see self::createTable()} o una
 * migración con {@see self::schema()}).
 */
final class PdoEventStore implements EventStore
{
    public const DEFAULT_TABLE = 'latinpay_webhook_events';
    public const DEFAULT_RETENTION_SECONDS = 2592000;
    private const PURGE_EVERY = 100;
    private readonly string $driver;
    private int $marks = 0;
    /** @throws InvalidConfigError */
    public function __construct(private readonly PDO $pdo, private readonly string $table = self::DEFAULT_TABLE, private readonly Clock $clock = new SystemClock(), private readonly int $retentionSeconds = self::DEFAULT_RETENTION_SECONDS)
    {
        $this->driver = PdoSupport::check($pdo, $table);
        if ($retentionSeconds < 3600) {
            throw new InvalidConfigError('retentionSeconds debe ser al menos una hora: LatinPay reintenta durante unos 81 minutos.');
        }
    }
    /**
     * Las sentencias que crean la tabla y su índice, para una migración.
     *
     * @return list<string>
     */
    public static function schema(string $driver, string $table = self::DEFAULT_TABLE): array
    {
        $eventId = $driver === 'mysql' ? 'VARCHAR(512) CHARACTER SET ascii NOT NULL' : ($driver === 'sqlite' ? 'TEXT NOT NULL' : 'VARCHAR(512) NOT NULL');
        return PdoSupport::schema($driver, $table, ["event_id {$eventId}", 'processed_at BIGINT NOT NULL'], 'event_id', 'processed_at');
    }
    /** Crea la tabla si no existe. En producción es mejor una migración con {@see self::schema()}. */
    public function createTable(): void
    {
        foreach (self::schema($this->driver, $this->table) as $statement) {
            $this->pdo->exec($statement);
        }
    }
    public function has(string $eventId): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM {$this->table} WHERE event_id = ?");
        $statement->execute([$eventId]);
        return $statement->fetchColumn() !== \false;
    }
    public function markProcessed(string $eventId): void
    {
        PdoSupport::insertIfAbsent($this->pdo, $this->driver, $this->table, 'event_id, processed_at', [$eventId, $this->clock->now()], 'event_id');
        if (++$this->marks % self::PURGE_EVERY === 0) {
            $this->purge();
        }
    }
    /** Borra los eventos más viejos que la retención. Se llama sola de vez en cuando; también puedes programarla. */
    public function purge(): void
    {
        $this->pdo->prepare("DELETE FROM {$this->table} WHERE processed_at < ?")->execute([$this->clock->now() - $this->retentionSeconds]);
    }
}
