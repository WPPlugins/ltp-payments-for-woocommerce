<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Connection\NonceRegistry;
use LTPPayments\WooCommerce\Orders\Database;
use LTPPayments\WooCommerce\Orders\Timestamp;
/**
 * El almacén de nonces sobre la base de datos del sitio (`ltp_payments_nonces`). `Connection` lo adapta al `NonceStore` del SDK
 * (anti-repetición de avisos).
 *
 * `reserve()` es ATÓMICO: la clave única `(scope, nonce)` hace que de dos avisos simultáneos con el mismo nonce solo uno
 * inserte; el otro recibe `false`. Un nonce vencido se borra antes de intentar y se puede reusar. Funciona con varios
 * procesos y servidores porque el estado vive en la base de datos, no en memoria.
 */
final class DatabaseNonceStore implements NonceRegistry
{
    /** El máximo de las columnas; un valor más largo se sustituye por su hash para no truncarse (y chocar) en silencio. */
    private const MAX_LENGTH = 191;
    public function __construct(private readonly Database $database, private readonly Clock $clock)
    {
    }
    public function reserve(string $scope, string $nonce, int $ttlSeconds): bool
    {
        $scope = self::fit($scope);
        $nonce = self::fit($nonce);
        $now = $this->clock->now();
        $table = $this->database->table(\LTPPayments\WooCommerce\Webhooks\WebhookSchema::NONCES);
        // Un nonce vencido deja de contar: se borra y se puede reservar de nuevo.
        $this->database->execute('DELETE FROM ' . $table . ' WHERE scope = %s AND nonce = %s AND expires_at <= %s', [$scope, $nonce, Timestamp::format($now)]);
        return $this->database->insertIgnore($table, ['scope' => $scope, 'nonce' => $nonce, 'expires_at' => Timestamp::format($now->modify('+' . max(1, $ttlSeconds) . ' seconds'))]) === 1;
    }
    /** Retención: borra los nonces vencidos. @return int Cuántos. */
    public function purgeExpired(): int
    {
        return $this->database->execute('DELETE FROM ' . $this->database->table(\LTPPayments\WooCommerce\Webhooks\WebhookSchema::NONCES) . ' WHERE expires_at <= %s', [Timestamp::format($this->clock->now())]);
    }
    private static function fit(string $value): string
    {
        return strlen($value) <= self::MAX_LENGTH ? $value : 'h:' . hash('sha256', $value);
    }
}
