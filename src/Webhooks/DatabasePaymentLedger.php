<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Orders\Database;
use LTPPayments\WooCommerce\Orders\PaymentFact;
use LTPPayments\WooCommerce\Orders\Timestamp;
/**
 * El libro de pagos por `payment_id` (`ltp_payments_payments`, diseño §4.2). Los eventos no traen hora: el orden se resuelve por
 * el estado de cada pago, y este libro es quien lo recuerda. La regla la pone {@see PaymentLedgerRules}; aquí solo se lee y
 * se guarda.
 */
final class DatabasePaymentLedger
{
    public function __construct(private readonly Database $database, private readonly Clock $clock)
    {
    }
    private function table(): string
    {
        return $this->database->table(\LTPPayments\WooCommerce\Webhooks\WebhookSchema::PAYMENTS);
    }
    /** El estado guardado de ese pago, o `null` si es la primera vez que se ve. */
    public function entryFor(string $paymentId): ?\LTPPayments\WooCommerce\Webhooks\LedgerEntry
    {
        $rows = $this->database->fetchAll('SELECT state FROM ' . $this->table() . ' WHERE payment_id = %s', [$paymentId]);
        return $rows === [] ? null : \LTPPayments\WooCommerce\Webhooks\LedgerEntry::tryFrom((string) $rows[0]['state']);
    }
    /**
     * Guarda (o actualiza) el estado de un pago con sus importes, a partir del hecho de LatinPay.
     *
     * @throws \InvalidArgumentException Si el hecho no es un pago (un vencimiento o una cancelación no tienen `payment_id`).
     */
    public function record(\LTPPayments\WooCommerce\Webhooks\LedgerEntry $state, PaymentFact $fact): void
    {
        if ($fact->paymentId === null || $fact->subtotal === null || $fact->commission === null || $fact->total === null) {
            throw new \InvalidArgumentException('Solo un pago (cobrado o revertido) se anota en el libro de pagos.');
        }
        $stamp = Timestamp::format($this->clock->now());
        $this->database->insertIgnore($this->table(), ['payment_id' => $fact->paymentId, 'receivable_id' => $fact->receivableId, 'state' => $state->value, 'subtotal' => $fact->subtotal->toText(), 'commission' => $fact->commission->toText(), 'total' => $fact->total->toText(), 'currency' => $fact->total->currency(), 'created_at' => $stamp, 'updated_at' => $stamp]);
        $this->database->execute('UPDATE ' . $this->table() . ' SET state = %s, updated_at = %s WHERE payment_id = %s AND state <> %s', [$state->value, $stamp, $fact->paymentId, $state->value]);
    }
}
