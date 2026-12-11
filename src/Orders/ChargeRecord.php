<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Money\Money;
/** Una fila de `ltp_payments_charges`, ya con tipos. */
final readonly class ChargeRecord
{
    public function __construct(
        public int $id,
        public int $orderId,
        public int $customerId,
        public string $sessionKey,
        public string $cartHash,
        public string $merchantReference,
        public string $idempotencyKey,
        /** El cuerpo exacto enviado; `null` una vez purgado (al pagar o por retención). */
        public ?string $requestJson,
        public ?string $receivableId,
        public ?string $lookupCode,
        public ?string $paymentUrl,
        public Money $amount,
        public string $commissionPayer,
        public \DateTimeImmutable $expiresAt,
        public \LTPPayments\WooCommerce\Orders\ChargeState $state,
        public ?\DateTimeImmutable $lockedUntil,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
        /** La huella HMAC de lo que se mandó a Core (reutilización estricta); `null` si no hay o ya se borró (al pagar o por retención). */
        public ?string $fingerprint = null
    )
    {
    }
    /**
     * @param array<string, string|null> $row
     * @throws DatabaseFailure Si la fila no tiene la forma esperada.
     */
    public static function fromRow(array $row): self
    {
        try {
            $state = \LTPPayments\WooCommerce\Orders\ChargeState::from(self::required($row, 'state'));
            return new self((int) self::required($row, 'id'), (int) self::required($row, 'order_id'), (int) ($row['customer_id'] ?? 0), $row['session_key'] ?? '', $row['cart_hash'] ?? '', self::required($row, 'merchant_reference'), self::required($row, 'idempotency_key'), $row['request_json'] ?? null, $row['receivable_id'] ?? null, $row['lookup_code'] ?? null, $row['payment_url'] ?? null, Money::fromText(self::required($row, 'amount'), self::required($row, 'currency')), $row['commission_payer'] ?? 'merchant', \LTPPayments\WooCommerce\Orders\Timestamp::parse(self::required($row, 'expires_at')), $state, isset($row['locked_until']) ? \LTPPayments\WooCommerce\Orders\Timestamp::parse($row['locked_until']) : null, \LTPPayments\WooCommerce\Orders\Timestamp::parse(self::required($row, 'created_at')), \LTPPayments\WooCommerce\Orders\Timestamp::parse(self::required($row, 'updated_at')), isset($row['fingerprint']) && $row['fingerprint'] !== '' ? $row['fingerprint'] : null);
        } catch (\ValueError|\Exception $error) {
            throw new \LTPPayments\WooCommerce\Orders\DatabaseFailure('Una fila de cobros tiene un formato inesperado.', 0, $error);
        }
    }
    /**
     * ¿Hay un código que todavía se puede pagar y el pedido no se ha pagado? (§7.1, D-19). Cuenta `creating` (Core pudo crearlo
     * aunque la respuesta se perdiera), `active`, `superseded` (sigue pagable hasta vencer, §7.7), `deletion_scheduled` (Core aún
     * acepta un pago dentro de la ventana de gracia) y `mismatch`, mientras no haya
     * vencido según el reloj local. Con el código vencido el bloqueo se levanta: el administrador puede resolver el caso a mano.
     */
    public function isLive(\DateTimeImmutable $now): bool
    {
        return match ($this->state) {
            \LTPPayments\WooCommerce\Orders\ChargeState::Creating, \LTPPayments\WooCommerce\Orders\ChargeState::Active, \LTPPayments\WooCommerce\Orders\ChargeState::Superseded, \LTPPayments\WooCommerce\Orders\ChargeState::DeletionScheduled, \LTPPayments\WooCommerce\Orders\ChargeState::Mismatch => $this->expiresAt->getTimestamp() > $now->getTimestamp(),
            \LTPPayments\WooCommerce\Orders\ChargeState::Expired, \LTPPayments\WooCommerce\Orders\ChargeState::Cancelled, \LTPPayments\WooCommerce\Orders\ChargeState::Paid => \false,
        };
    }
    /** El cobro como lo ven las decisiones (sin el cuerpo enviado). */
    public function snapshot(): \LTPPayments\WooCommerce\Orders\ChargeSnapshot
    {
        return new \LTPPayments\WooCommerce\Orders\ChargeSnapshot($this->state, $this->amount, $this->expiresAt);
    }
    /** @param array<string, string|null> $row */
    private static function required(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if ($value === null || $value === '') {
            throw new \InvalidArgumentException('Falta la columna ' . $column);
        }
        return $value;
    }
}
