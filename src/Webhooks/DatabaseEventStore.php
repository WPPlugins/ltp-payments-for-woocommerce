<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Connection\ProcessedEvents;
use LTPPayments\WooCommerce\Orders\Database;
use LTPPayments\WooCommerce\Orders\Timestamp;
/**
 * Los eventos recibidos (`ltp_payments_events`): el almacén de «ya procesados» que consulta el verificador (`Connection` lo adapta
 * al `EventStore` del SDK) y la cola de huérfanos de §4.1.
 *
 * Un evento `pending_link` (su cobro aún no está enlazado a un pedido) NO cuenta como procesado: si LatinPay lo reenvía, se
 * vuelve a evaluar. Solo `applied` e `ignored` lo son.
 */
final class DatabaseEventStore implements ProcessedEvents
{
    public function __construct(private readonly Database $database, private readonly Clock $clock)
    {
    }
    private function table(): string
    {
        return $this->database->table(\LTPPayments\WooCommerce\Webhooks\WebhookSchema::EVENTS);
    }
    public function has(string $eventId): bool
    {
        $state = $this->stateOf($eventId);
        return $state !== null && $state->isProcessed();
    }
    /** Lo llama quien procesa, DESPUÉS de aplicar el evento con éxito. Borra el cuerpo crudo guardado. */
    public function markProcessed(string $eventId): void
    {
        $this->finish($eventId, \LTPPayments\WooCommerce\Webhooks\EventState::Applied);
    }
    /** Aceptado y descartado a propósito (por ejemplo un vencimiento sin pedido). */
    public function markIgnored(string $eventId, string $eventType = ''): void
    {
        $this->finish($eventId, \LTPPayments\WooCommerce\Webhooks\EventState::Ignored, $eventType);
    }
    /**
     * Guarda un aviso cuyo cobro aún no está enlazado a ningún pedido, tal como llegó, para aplicarlo al enlazar (FL4). Si el
     * evento ya estaba guardado (un reenvío), no cambia nada.
     */
    public function queueOrphan(string $eventId, string $eventType, ?string $receivableId, string $rawBody): void
    {
        $stamp = Timestamp::format($this->clock->now());
        $this->database->insertIgnore($this->table(), ['event_id' => $eventId, 'event_type' => $eventType, 'receivable_id' => $receivableId, 'state' => \LTPPayments\WooCommerce\Webhooks\EventState::PendingLink->value, 'raw_body' => $rawBody, 'created_at' => $stamp, 'updated_at' => $stamp]);
    }
    /**
     * Los avisos en espera de ese cobro, del más antiguo al más reciente (se drenan al enlazarlo).
     *
     * @return list<StoredEvent>
     */
    public function pendingFor(string $receivableId): array
    {
        return $this->stored('WHERE receivable_id = %s AND state = %s ORDER BY id ASC', [$receivableId, \LTPPayments\WooCommerce\Webhooks\EventState::PendingLink->value]);
    }
    /**
     * Todos los avisos que siguen sin enlazar (de cualquier cobro), del más antiguo al más reciente y acotado: el
     * mantenimiento diario los reintenta y avisa de los que envejecen.
     *
     * @return list<StoredEvent>
     */
    public function allPending(int $limit = 200): array
    {
        return $this->stored('WHERE state = %s ORDER BY id ASC LIMIT ' . max(1, min(1000, $limit)), [\LTPPayments\WooCommerce\Webhooks\EventState::PendingLink->value]);
    }
    /**
     * @param list<string|int> $params
     * @return list<StoredEvent>
     */
    private function stored(string $tail, array $params): array
    {
        $rows = $this->database->fetchAll('SELECT event_id, event_type, receivable_id, raw_body, state, created_at FROM ' . $this->table() . ' ' . $tail, $params);
        $events = [];
        foreach ($rows as $row) {
            $state = \LTPPayments\WooCommerce\Webhooks\EventState::tryFrom((string) $row['state']);
            if ($state === null) {
                continue;
            }
            try {
                $createdAt = isset($row['created_at']) ? Timestamp::parse((string) $row['created_at']) : null;
            } catch (\Exception) {
                $createdAt = null;
            }
            $events[] = new \LTPPayments\WooCommerce\Webhooks\StoredEvent((string) $row['event_id'], (string) $row['event_type'], $row['receivable_id'], $row['raw_body'], $state, $createdAt);
        }
        return $events;
    }
    public function stateOf(string $eventId): ?\LTPPayments\WooCommerce\Webhooks\EventState
    {
        $rows = $this->database->fetchAll('SELECT state FROM ' . $this->table() . ' WHERE event_id = %s', [$eventId]);
        return $rows === [] ? null : \LTPPayments\WooCommerce\Webhooks\EventState::tryFrom((string) $rows[0]['state']);
    }
    /**
     * Retención: borra los eventos procesados y los huérfanos que llevan más de `$days` días.
     *
     * @return int Cuántos.
     */
    public function purgeOlderThan(int $days): int
    {
        return $this->database->execute('DELETE FROM ' . $this->table() . ' WHERE updated_at < %s', [Timestamp::format($this->clock->now()->modify('-' . max(1, $days) . ' days'))]);
    }
    private function finish(string $eventId, \LTPPayments\WooCommerce\Webhooks\EventState $state, string $eventType = ''): void
    {
        $stamp = Timestamp::format($this->clock->now());
        // El evento puede no existir aún (llegó y se procesó en el acto): se crea ya terminado.
        $this->database->insertIgnore($this->table(), ['event_id' => $eventId, 'event_type' => $eventType, 'receivable_id' => null, 'state' => $state->value, 'raw_body' => null, 'created_at' => $stamp, 'updated_at' => $stamp]);
        // Y si ya existía (en cola), pasa a terminado y suelta el cuerpo crudo. Un `applied` no se degrada a `ignored`.
        $this->database->execute('UPDATE ' . $this->table() . ' SET state = %s, raw_body = NULL, updated_at = %s WHERE event_id = %s AND state <> %s AND state <> %s', [$state->value, $stamp, $eventId, \LTPPayments\WooCommerce\Webhooks\EventState::Applied->value, $state->value]);
    }
}
