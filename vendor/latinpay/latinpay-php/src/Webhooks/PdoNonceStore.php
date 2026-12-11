<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Support\Clock;
use LTPPaymentsVendor\LatinPay\Support\SystemClock;
use PDO;
/**
 * {@see NonceStore} persistente y atómico sobre una base de datos (PDO): SQLite, MySQL o PostgreSQL. Es el que se usa en
 * producción con varios procesos o servidores (php-fpm, Apache…), donde un almacén en memoria no protege nada.
 *
 * La atomicidad la da la CLAVE ÚNICA (`scope`, `nonce`): dos procesos que reservan el mismo nonce a la vez no pueden ganar los
 * dos. Una reserva VENCIDA del mismo nonce se borra antes de reservar. La reserva sigue vigente hasta `ahora + ttl`
 * INCLUSIVE: se borra solo cuando `expires_at < ahora`.
 *
 * Requisitos: un `\PDO` con `PDO::ERRMODE_EXCEPTION` y la tabla creada ({@see self::createTable()} o la migración con
 * {@see self::schema()}). No uses la conexión de un `\PDO` que esté sin conexión estable (por ejemplo, una réplica de solo lectura).
 */
final class PdoNonceStore implements NonceStore
{
    public const DEFAULT_TABLE = 'latinpay_webhook_nonces';
    /** Cada tantas reservas se borran las vencidas de TODA la tabla (el resto del tiempo, solo la del nonce que se reserva). */
    private const PURGE_EVERY = 100;
    private readonly string $driver;
    private int $reservations = 0;
    /** @throws InvalidConfigError */
    public function __construct(private readonly PDO $pdo, private readonly string $table = self::DEFAULT_TABLE, private readonly Clock $clock = new SystemClock())
    {
        $this->driver = PdoSupport::check($pdo, $table);
    }
    /**
     * Las sentencias que crean la tabla y su índice, para una migración.
     *
     * @return list<string>
     */
    public static function schema(string $driver, string $table = self::DEFAULT_TABLE): array
    {
        $text = $driver === 'sqlite' ? 'TEXT NOT NULL' : 'VARCHAR(%d) NOT NULL';
        $scope = $driver === 'mysql' ? 'VARCHAR(128) CHARACTER SET ascii NOT NULL' : sprintf($text, 128);
        $nonce = $driver === 'mysql' ? 'VARCHAR(512) CHARACTER SET ascii NOT NULL' : sprintf($text, 512);
        return PdoSupport::schema($driver, $table, ["scope {$scope}", "nonce {$nonce}", 'expires_at BIGINT NOT NULL'], 'scope, nonce', 'expires_at');
    }
    /** Crea la tabla si no existe. En producción es mejor una migración con {@see self::schema()}. */
    public function createTable(): void
    {
        foreach (self::schema($this->driver, $this->table) as $statement) {
            $this->pdo->exec($statement);
        }
    }
    public function reserve(string $scope, string $nonce, int $ttlSeconds): bool
    {
        $now = $this->clock->now();
        // 1) Una reserva vencida de ESTE nonce ya no cuenta: se borra. Una vigente (incluido el segundo en que vence) se queda.
        $this->pdo->prepare("DELETE FROM {$this->table} WHERE scope = ? AND nonce = ? AND expires_at < ?")->execute([$scope, $nonce, $now]);
        // 2) La clave única decide la carrera: solo UNA llamada inserta la fila.
        $reserved = PdoSupport::insertIfAbsent($this->pdo, $this->driver, $this->table, 'scope, nonce, expires_at', [$scope, $nonce, $now + $ttlSeconds], 'scope, nonce');
        if ($reserved && ++$this->reservations % self::PURGE_EVERY === 0) {
            $this->purge();
        }
        return $reserved;
    }
    /** Borra las reservas vencidas de toda la tabla. Se llama sola de vez en cuando; también puedes programarla. */
    public function purge(): void
    {
        $this->pdo->prepare("DELETE FROM {$this->table} WHERE expires_at < ?")->execute([$this->clock->now()]);
    }
}
