<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\Clock;
/**
 * El registro de «Requiere atención» (tabla `ltp_payments_alerts`). Dueño de la tabla: nadie más la lee ni la escribe.
 *
 * Una alerta es un caso que un humano debe mirar (pago fuera de lo esperado, código vencido sin confirmación, cobro
 * desajustado…). No cambia nada por sí sola: la nota en el pedido la deja quien la levanta. Solo base de datos local: nunca
 * consulta a LatinPay (D-25).
 */
final class AlertLog
{
    /** Largo máximo de la nota de auditoría de una revisión. */
    public const MAX_NOTE_LENGTH = 500;
    private const MAX_DETAIL_LENGTH = 200;
    private const COLUMNS = 'id, kind, order_id, receivable_id, payment_id, details, state, created_at, reviewed_at, reviewed_by, review_note';
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\Database $database, private readonly Clock $clock)
    {
    }
    private function table(): string
    {
        return $this->database->table(\LTPPayments\WooCommerce\Orders\AlertsSchema::TABLE);
    }
    /**
     * Levanta una alerta. Si ya existía la misma (mismo tipo, pedido, cobro y pago), no hace nada.
     *
     * @param array<string, string> $details Importes y estados para el texto. Los valores se recortan.
     * @return bool `true` si es una alerta nueva.
     * @throws DatabaseFailure
     */
    public function raise(\LTPPayments\WooCommerce\Orders\AlertKind $kind, ?int $orderId = null, ?string $receivableId = null, ?string $paymentId = null, array $details = []): bool
    {
        $clean = [];
        foreach ($details as $key => $value) {
            $clean[$key] = mb_substr($value, 0, self::MAX_DETAIL_LENGTH);
        }
        return $this->database->insertIgnore($this->table(), ['dedupe_key' => self::dedupeKey($kind, $orderId, $receivableId, $paymentId), 'kind' => $kind->value, 'order_id' => $orderId, 'receivable_id' => $receivableId, 'payment_id' => $paymentId, 'details' => $clean === [] ? null : json_encode($clean, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 'state' => \LTPPayments\WooCommerce\Orders\AlertState::Open->value, 'created_at' => \LTPPayments\WooCommerce\Orders\Timestamp::format($this->clock->now())]) === 1;
    }
    /**
     * Los casos abiertos, los más recientes primero.
     *
     * @return list<AlertRecord>
     * @throws DatabaseFailure
     */
    public function open(int $limit = 100): array
    {
        return $this->many('WHERE state = %s ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)), [\LTPPayments\WooCommerce\Orders\AlertState::Open->value]);
    }
    /**
     * Los últimos casos ya cerrados (revisados o resueltos), para ver qué se hizo.
     *
     * @return list<AlertRecord>
     * @throws DatabaseFailure
     */
    public function recentlyClosed(int $limit = 20): array
    {
        return $this->many('WHERE state <> %s ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), [\LTPPayments\WooCommerce\Orders\AlertState::Open->value]);
    }
    /** @throws DatabaseFailure */
    public function countOpen(): int
    {
        $rows = $this->database->fetchAll('SELECT COUNT(*) AS total FROM ' . $this->table() . ' WHERE state = %s', [\LTPPayments\WooCommerce\Orders\AlertState::Open->value]);
        return (int) ($rows[0]['total'] ?? 0);
    }
    /** @throws DatabaseFailure */
    public function find(int $id): ?\LTPPayments\WooCommerce\Orders\AlertRecord
    {
        return $this->many('WHERE id = %d', [$id])[0] ?? null;
    }
    /**
     * Marca un caso abierto como revisado por una persona. La nota es obligatoria (auditoría).
     *
     * @return bool `false` si el caso no existe, ya estaba cerrado o la nota está vacía.
     * @throws DatabaseFailure
     */
    public function review(int $id, int $userId, string $note): bool
    {
        $note = mb_substr(trim($note), 0, self::MAX_NOTE_LENGTH);
        if ($note === '' || $userId <= 0) {
            return \false;
        }
        return $this->database->execute('UPDATE ' . $this->table() . ' SET state = %s, reviewed_at = %s, reviewed_by = %d, review_note = %s WHERE id = %d AND state = %s', [\LTPPayments\WooCommerce\Orders\AlertState::Reviewed->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($this->clock->now()), $userId, $note, $id, \LTPPayments\WooCommerce\Orders\AlertState::Open->value]) === 1;
    }
    /**
     * Cierra solas las alertas abiertas de un pedido (por ejemplo «vencido sin confirmación» cuando después llega el pago o
     * se cancela). Sin `$kinds`, todas las del pedido.
     *
     * @param list<AlertKind> $kinds
     * @return int Alertas cerradas.
     * @throws DatabaseFailure
     */
    public function resolveForOrder(int $orderId, array $kinds = []): int
    {
        $params = [\LTPPayments\WooCommerce\Orders\AlertState::Resolved->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($this->clock->now()), $orderId, \LTPPayments\WooCommerce\Orders\AlertState::Open->value];
        $filter = '';
        if ($kinds !== []) {
            $filter = ' AND kind IN (' . implode(', ', array_fill(0, count($kinds), '%s')) . ')';
            foreach ($kinds as $kind) {
                $params[] = $kind->value;
            }
        }
        return $this->database->execute('UPDATE ' . $this->table() . ' SET state = %s, reviewed_at = %s WHERE order_id = %d AND state = %s' . $filter, $params);
    }
    /**
     * Retención: borra los casos cerrados hace más de `$days` días. Mantenimiento local.
     *
     * @return int Filas borradas.
     */
    public function purgeClosedOlderThan(int $days): int
    {
        return $this->database->execute('DELETE FROM ' . $this->table() . ' WHERE state <> %s AND reviewed_at IS NOT NULL AND reviewed_at < %s', [\LTPPayments\WooCommerce\Orders\AlertState::Open->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($this->clock->now()->modify('-' . max(1, $days) . ' days'))]);
    }
    /** La clave que distingue un caso de otro: tipo, pedido, cobro y pago. */
    public static function dedupeKey(\LTPPayments\WooCommerce\Orders\AlertKind $kind, ?int $orderId, ?string $receivableId, ?string $paymentId): string
    {
        return substr(implode('|', [$kind->value, $orderId ?? '-', $receivableId ?? '-', $paymentId ?? '-']), 0, 191);
    }
    /**
     * @param list<string|int> $params
     * @return list<AlertRecord>
     */
    private function many(string $tail, array $params): array
    {
        $rows = $this->database->fetchAll('SELECT ' . self::COLUMNS . ' FROM ' . $this->table() . ' ' . $tail, $params);
        return array_map(static fn(array $row): \LTPPayments\WooCommerce\Orders\AlertRecord => \LTPPayments\WooCommerce\Orders\AlertRecord::fromRow($row), $rows);
    }
}
