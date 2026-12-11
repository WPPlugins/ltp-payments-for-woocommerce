<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Una fila de `ltp_payments_alerts`, ya con tipos. */
final readonly class AlertRecord
{
    /** @param array<string, string> $details Datos para el texto (importes, estado del pedido…). Nunca datos del pagador. */
    public function __construct(public int $id, public \LTPPayments\WooCommerce\Orders\AlertKind $kind, public ?int $orderId, public ?string $receivableId, public ?string $paymentId, public array $details, public \LTPPayments\WooCommerce\Orders\AlertState $state, public \DateTimeImmutable $createdAt, public ?\DateTimeImmutable $reviewedAt, public ?int $reviewedBy, public ?string $reviewNote)
    {
    }
    /**
     * @param array<string, string|null> $row
     * @throws DatabaseFailure Si la fila no tiene la forma esperada.
     */
    public static function fromRow(array $row): self
    {
        try {
            $details = [];
            $decoded = isset($row['details']) && $row['details'] !== '' ? json_decode($row['details'], \true) : [];
            foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $details[$key] = $value;
                }
            }
            return new self((int) ($row['id'] ?? 0), \LTPPayments\WooCommerce\Orders\AlertKind::from((string) ($row['kind'] ?? '')), isset($row['order_id']) ? (int) $row['order_id'] : null, $row['receivable_id'] ?? null, $row['payment_id'] ?? null, $details, \LTPPayments\WooCommerce\Orders\AlertState::from((string) ($row['state'] ?? '')), \LTPPayments\WooCommerce\Orders\Timestamp::parse((string) ($row['created_at'] ?? '')), isset($row['reviewed_at']) ? \LTPPayments\WooCommerce\Orders\Timestamp::parse($row['reviewed_at']) : null, isset($row['reviewed_by']) ? (int) $row['reviewed_by'] : null, $row['review_note'] ?? null);
        } catch (\ValueError|\Exception $error) {
            throw new \LTPPayments\WooCommerce\Orders\DatabaseFailure('Una fila de alertas tiene un formato inesperado.', 0, $error);
        }
    }
}
