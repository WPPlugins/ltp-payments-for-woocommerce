<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * El enlace pedido↔cobro (tabla `ltp_payments_charges`, diseño §5). Dueño de la tabla: nadie más la lee ni la escribe.
 *
 * Todo el tiempo se pasa por parámetro (`$now`): el repositorio no tiene reloj propio y se prueba sin esperar.
 *
 *  - **Reclamar** ({@see self::claim()}): inserta la fila `creating` con la clave de idempotencia y el cuerpo exacto ANTES de
 *    llamar a Core. El índice único del pedido es el cerrojo de creación: dos peticiones a la vez no crean dos cobros (FL6).
 *  - **Enlazar** ({@see self::link()}): tras la respuesta de Core guarda `receivable_id`, el código y el enlace de pago.
 *  - **Cerrojo por pedido** ({@see self::acquireLock()}): reserva atómica por fila con caducidad; por sitio, sin `GET_LOCK`
 *    global de MySQL (PH4). VERIFICAR: la interacción con las transacciones de WooCommerce se comprueba en integración.
 */
final class ChargeRepository
{
    private const COLUMNS = 'id, order_id, customer_id, session_key, cart_hash, merchant_reference, idempotency_key, request_json, ' . 'receivable_id, lookup_code, payment_url, amount, currency, commission_payer, fingerprint, expires_at, state, locked_until, created_at, updated_at';
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\Database $database)
    {
    }
    public function table(): string
    {
        return $this->database->table(\LTPPayments\WooCommerce\Orders\ChargesSchema::TABLE);
    }
    /**
     * Reclama el pedido para crearle un cobro. Si ya tenía uno, no crea nada y devuelve el existente.
     *
     * @throws DatabaseFailure
     */
    public function claim(\LTPPayments\WooCommerce\Orders\ChargeDraft $draft, \DateTimeImmutable $now): \LTPPayments\WooCommerce\Orders\ClaimResult
    {
        $stamp = \LTPPayments\WooCommerce\Orders\Timestamp::format($now);
        $inserted = $this->database->insertIgnore($this->table(), ['order_id' => $draft->orderId, 'customer_id' => $draft->customerId, 'session_key' => $draft->sessionKey, 'cart_hash' => $draft->cartHash, 'merchant_reference' => $draft->merchantReference, 'idempotency_key' => $draft->idempotencyKey, 'request_json' => $draft->requestJson, 'receivable_id' => null, 'lookup_code' => null, 'payment_url' => null, 'amount' => $draft->amount->toText(), 'currency' => $draft->amount->currency(), 'commission_payer' => $draft->commissionPayer, 'fingerprint' => $draft->fingerprint, 'expires_at' => \LTPPayments\WooCommerce\Orders\Timestamp::format($draft->expiresAt), 'state' => \LTPPayments\WooCommerce\Orders\ChargeState::Creating->value, 'locked_until' => null, 'created_at' => $stamp, 'updated_at' => $stamp]);
        $record = $this->findByOrder($draft->orderId);
        if ($record === null) {
            // Chocó con otra clave única (la fila no es de este pedido) o desapareció: no hay un cobro que devolver.
            throw new \LTPPayments\WooCommerce\Orders\DatabaseFailure('No se pudo reclamar el cobro del pedido.');
        }
        return new \LTPPayments\WooCommerce\Orders\ClaimResult($inserted === 1, $record);
    }
    /**
     * Cierra el intento anterior de un pedido y abre uno nuevo en la MISMA fila (el pedido solo admite una, `order_id` es único): vuelve a
     * `creating` con la clave, el cuerpo y la huella del borrador, sin el cobro anterior (`receivable_id`, código y enlace). Se usa cuando
     * Core devolvió un cobro con el borrado ya programado (D3): ese cobro no sirve y se pide otro con una clave nueva. Un cobro ya pagado
     * no se toca.
     *
     * @return bool `true` si reabrió la fila.
     * @throws DatabaseFailure
     */
    public function restart(\LTPPayments\WooCommerce\Orders\ChargeDraft $draft, \DateTimeImmutable $now): bool
    {
        return $this->database->execute('UPDATE ' . $this->table() . ' SET cart_hash = %s, merchant_reference = %s, idempotency_key = %s, request_json = %s, ' . 'receivable_id = NULL, lookup_code = NULL, payment_url = NULL, amount = %s, currency = %s, commission_payer = %s, fingerprint = ' . ($draft->fingerprint === null ? 'NULL' : '%s') . ', expires_at = %s, state = %s, updated_at = %s WHERE order_id = %d AND state <> %s', [$draft->cartHash, $draft->merchantReference, $draft->idempotencyKey, $draft->requestJson, $draft->amount->toText(), $draft->amount->currency(), $draft->commissionPayer, ...$draft->fingerprint === null ? [] : [$draft->fingerprint], \LTPPayments\WooCommerce\Orders\Timestamp::format($draft->expiresAt), \LTPPayments\WooCommerce\Orders\ChargeState::Creating->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($now), $draft->orderId, \LTPPayments\WooCommerce\Orders\ChargeState::Paid->value]) === 1;
    }
    /** @throws DatabaseFailure */
    public function findByOrder(int $orderId): ?\LTPPayments\WooCommerce\Orders\ChargeRecord
    {
        return $this->one('WHERE order_id = %d', [$orderId]);
    }
    /** @throws DatabaseFailure */
    public function findByReceivable(string $receivableId): ?\LTPPayments\WooCommerce\Orders\ChargeRecord
    {
        return $this->one('WHERE receivable_id = %s', [$receivableId]);
    }
    /**
     * El cobro abierto (`active`) más reciente de este cliente o, si es invitado, de esta sesión (§7.7).
     *
     * @throws DatabaseFailure
     */
    public function findOpenFor(int $customerId, string $sessionKey): ?\LTPPayments\WooCommerce\Orders\ChargeRecord
    {
        if ($customerId > 0) {
            return $this->one('WHERE customer_id = %d AND state = %s ORDER BY id DESC LIMIT 1', [$customerId, \LTPPayments\WooCommerce\Orders\ChargeState::Active->value]);
        }
        if ($sessionKey !== '') {
            return $this->one('WHERE customer_id = 0 AND session_key = %s AND state = %s ORDER BY id DESC LIMIT 1', [$sessionKey, \LTPPayments\WooCommerce\Orders\ChargeState::Active->value]);
        }
        return null;
    }
    /**
     * Guarda lo que devolvió Core y pasa el cobro de `creating` a `active`. Idempotente: repetir con el mismo
     * `receivable_id` (una respuesta repetida) devuelve `true` sin cambiar nada.
     *
     * @return bool `false` si el pedido no tiene un cobro por enlazar (no está en `creating` ni ya enlazado a ese cobro).
     * @throws DatabaseFailure Si ese `receivable_id` ya pertenece a OTRO pedido (clave única).
     */
    public function link(int $orderId, string $receivableId, string $lookupCode, ?string $paymentUrl, \DateTimeImmutable $now): bool
    {
        $affected = $this->database->execute('UPDATE ' . $this->table() . ' SET receivable_id = %s, lookup_code = %s, payment_url = ' . ($paymentUrl === null ? 'NULL' : '%s') . ', state = %s, updated_at = %s WHERE order_id = %d AND state = %s', [$receivableId, $lookupCode, ...$paymentUrl === null ? [] : [$paymentUrl], \LTPPayments\WooCommerce\Orders\ChargeState::Active->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($now), $orderId, \LTPPayments\WooCommerce\Orders\ChargeState::Creating->value]);
        if ($affected === 1) {
            return \true;
        }
        return $this->findByOrder($orderId)?->receivableId === $receivableId;
    }
    /**
     * Cambia el estado de un cobro. `paid` es terminal: ningún otro estado lo sobrescribe. Al cancelarse o vencer, la huella de la
     * reutilización se borra en el acto (ese cobro ya no se reutiliza y la huella se trata como dato del pagador, FL10); el cuerpo
     * enviado sigue hasta la retención.
     *
     * @return bool `true` si cambió una fila.
     * @throws DatabaseFailure
     */
    public function markState(int $orderId, \LTPPayments\WooCommerce\Orders\ChargeState $state, \DateTimeImmutable $now): bool
    {
        $guard = $state === \LTPPayments\WooCommerce\Orders\ChargeState::Paid ? '' : ' AND state <> %s';
        $dropFingerprint = $state === \LTPPayments\WooCommerce\Orders\ChargeState::Cancelled || $state === \LTPPayments\WooCommerce\Orders\ChargeState::Expired ? ', fingerprint = NULL' : '';
        return $this->database->execute('UPDATE ' . $this->table() . ' SET state = %s, updated_at = %s' . $dropFingerprint . ' WHERE order_id = %d' . $guard, [$state->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($now), $orderId, ...$guard === '' ? [] : [\LTPPayments\WooCommerce\Orders\ChargeState::Paid->value]]) === 1;
    }
    /**
     * `receivable.deletion_scheduled`: el cobro deja de reutilizarse, pero sigue contando como vivo (un pago dentro de la ventana de
     * gracia se aplica con normalidad). Solo pasa de `active` o `mismatch`: un cobro ya pagado, vencido o anulado no vuelve atrás por
     * un aviso que llega tarde. Un cobro `superseded` NO cambia: ya no se reutiliza y conserva la marca con la que `Orders\Decision`
     * avisa «pagó el código reemplazado» (si pasara a `deletion_scheduled` esa marca se perdería).
     *
     * @return bool `true` si cambió una fila.
     * @throws DatabaseFailure
     */
    public function markDeletionScheduled(int $orderId, \DateTimeImmutable $now): bool
    {
        return $this->database->execute('UPDATE ' . $this->table() . ' SET state = %s, updated_at = %s WHERE order_id = %d AND state IN (%s, %s)', [\LTPPayments\WooCommerce\Orders\ChargeState::DeletionScheduled->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($now), $orderId, \LTPPayments\WooCommerce\Orders\ChargeState::Active->value, \LTPPayments\WooCommerce\Orders\ChargeState::Mismatch->value]) === 1;
    }
    /**
     * Toma el cerrojo del pedido por `$ttlSeconds`. Atómico: `UPDATE … WHERE` libre o vencido. Un cerrojo vencido (el
     * proceso murió) se puede volver a tomar.
     *
     * @return ChargeLock|null `null` si otro proceso lo tiene vigente o el pedido no tiene cobro.
     * @throws DatabaseFailure
     */
    public function acquireLock(int $orderId, \DateTimeImmutable $now, int $ttlSeconds): ?\LTPPayments\WooCommerce\Orders\ChargeLock
    {
        $until = $now->modify('+' . max(1, $ttlSeconds) . ' seconds');
        $affected = $this->database->execute('UPDATE ' . $this->table() . ' SET locked_until = %s WHERE order_id = %d AND (locked_until IS NULL OR locked_until <= %s)', [\LTPPayments\WooCommerce\Orders\Timestamp::format($until), $orderId, \LTPPayments\WooCommerce\Orders\Timestamp::format($now)]);
        return $affected === 1 ? new \LTPPayments\WooCommerce\Orders\ChargeLock($orderId, $until) : null;
    }
    /** Libera SOLO el cerrojo que se tomó (si ya venció y otro lo tomó, no lo toca). */
    public function releaseLock(\LTPPayments\WooCommerce\Orders\ChargeLock $lock): void
    {
        $this->database->execute('UPDATE ' . $this->table() . ' SET locked_until = NULL WHERE order_id = %d AND locked_until = %s', [$lock->orderId, \LTPPayments\WooCommerce\Orders\Timestamp::format($lock->until)]);
    }
    /**
     * Descarta un cobro que Core rechazó de forma DEFINITIVA (validación, cupo, credencial): borra la fila `creating` que nunca
     * llegó a enlazarse, para que el siguiente intento del cliente arme un cuerpo nuevo (otro documento, por ejemplo) con la
     * misma clave. NO se usa ante un resultado incierto: ahí el siguiente intento repite el cuerpo guardado (FL5).
     *
     * @return bool `true` si borró la fila.
     * @throws DatabaseFailure
     */
    public function discardUncreated(int $orderId): bool
    {
        return $this->database->execute('DELETE FROM ' . $this->table() . ' WHERE order_id = %d AND state = %s AND receivable_id IS NULL', [$orderId, \LTPPayments\WooCommerce\Orders\ChargeState::Creating->value]) === 1;
    }
    /** ¿Existe algún cobro con un código todavía pagable? (para decidir si se ofrece la acción masiva «Cancelar»). */
    public function hasLive(\DateTimeImmutable $now): bool
    {
        return $this->database->fetchAll('SELECT id FROM ' . $this->table() . ' WHERE state IN (%s, %s, %s, %s, %s) AND expires_at > %s LIMIT 1', [\LTPPayments\WooCommerce\Orders\ChargeState::Creating->value, \LTPPayments\WooCommerce\Orders\ChargeState::Active->value, \LTPPayments\WooCommerce\Orders\ChargeState::Superseded->value, \LTPPayments\WooCommerce\Orders\ChargeState::DeletionScheduled->value, \LTPPayments\WooCommerce\Orders\ChargeState::Mismatch->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($now)]) !== [];
    }
    /**
     * Cobros cuyo código ya venció según el reloj local pero que nadie cerró: ni pago ni `receivable.expired` (§4.3, D-25).
     * Los más recientes primero, acotado. Alimenta el barrido diario de «vencido sin confirmación».
     *
     * @return list<ChargeRecord>
     * @throws DatabaseFailure
     */
    public function findExpiredUnclosed(\DateTimeImmutable $now, int $limit = 200, int $sinceDays = 60): array
    {
        $rows = $this->database->fetchAll('SELECT ' . self::COLUMNS . ' FROM ' . $this->table() . ' WHERE state IN (%s, %s, %s, %s) AND expires_at < %s AND expires_at > %s ' . 'ORDER BY expires_at DESC LIMIT ' . max(1, min(1000, $limit)), [\LTPPayments\WooCommerce\Orders\ChargeState::Active->value, \LTPPayments\WooCommerce\Orders\ChargeState::Superseded->value, \LTPPayments\WooCommerce\Orders\ChargeState::DeletionScheduled->value, \LTPPayments\WooCommerce\Orders\ChargeState::Mismatch->value, \LTPPayments\WooCommerce\Orders\Timestamp::format($now), \LTPPayments\WooCommerce\Orders\Timestamp::format($now->modify('-' . max(1, $sinceDays) . ' days'))]);
        return array_map(static fn(array $row): \LTPPayments\WooCommerce\Orders\ChargeRecord => \LTPPayments\WooCommerce\Orders\ChargeRecord::fromRow($row), $rows);
    }
    /** Borra el cuerpo enviado (datos del pagador) y su huella al confirmar el pago (diseño §5, FL10). */
    public function purgeRequest(int $orderId, \DateTimeImmutable $now): void
    {
        $this->database->execute('UPDATE ' . $this->table() . ' SET request_json = NULL, fingerprint = NULL, updated_at = %s WHERE order_id = %d', [\LTPPayments\WooCommerce\Orders\Timestamp::format($now), $orderId]);
    }
    /**
     * Retención: borra el cuerpo enviado (datos del pagador) y la huella de los cobros que vencieron antes de `$before`.
     * Mantenimiento local, sin red.
     *
     * @return int Cobros limpiados.
     */
    public function purgeStaleRequests(\DateTimeImmutable $before): int
    {
        return $this->database->execute('UPDATE ' . $this->table() . ' SET request_json = NULL, fingerprint = NULL WHERE (request_json IS NOT NULL OR fingerprint IS NOT NULL) AND expires_at < %s', [\LTPPayments\WooCommerce\Orders\Timestamp::format($before)]);
    }
    /**
     * Los pedidos cuyos datos del pagador purgaría {@see self::purgeStaleRequests()} con esa fecha (para borrar también el
     * documento guardado en el pedido). Acotado.
     *
     * @return list<int>
     */
    public function staleRequestOrderIds(\DateTimeImmutable $before, int $limit = 500): array
    {
        $rows = $this->database->fetchAll('SELECT order_id FROM ' . $this->table() . ' WHERE request_json IS NOT NULL AND expires_at < %s ORDER BY id ASC LIMIT ' . max(1, min(2000, $limit)), [\LTPPayments\WooCommerce\Orders\Timestamp::format($before)]);
        return array_map(static fn(array $row): int => (int) $row['order_id'], $rows);
    }
    /** @param list<string|int> $params */
    private function one(string $where, array $params): ?\LTPPayments\WooCommerce\Orders\ChargeRecord
    {
        $rows = $this->database->fetchAll('SELECT ' . self::COLUMNS . ' FROM ' . $this->table() . ' ' . $where, $params);
        return $rows === [] ? null : \LTPPayments\WooCommerce\Orders\ChargeRecord::fromRow($rows[0]);
    }
}
