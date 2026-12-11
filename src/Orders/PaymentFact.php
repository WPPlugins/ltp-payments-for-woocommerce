<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Money\Money;
/**
 * El hecho que dice LatinPay, ya convertido a un tipo propio (el adaptador de eventos lo arma desde el aviso verificado).
 *
 * Hoy el evento del SDK solo trae `amount`: el adaptador pone `subtotal = amount` y `commission = 0` (diseño §13.1,
 * «contratos provisionales»). Con la comisión a cargo del comercio, `total` = `subtotal`.
 */
final readonly class PaymentFact
{
    private function __construct(public \LTPPayments\WooCommerce\Orders\PaymentFactType $type, public string $receivableId, public ?string $paymentId, public ?Money $subtotal, public ?Money $commission, public ?Money $total)
    {
    }
    /**
     * `payment.succeeded`.
     *
     * @throws \InvalidArgumentException Si las tres monedas no coinciden.
     */
    public static function succeeded(string $paymentId, string $receivableId, Money $subtotal, Money $commission, Money $total): self
    {
        return self::withAmounts(\LTPPayments\WooCommerce\Orders\PaymentFactType::Succeeded, $paymentId, $receivableId, $subtotal, $commission, $total);
    }
    /**
     * `payment.reversed`.
     *
     * @throws \InvalidArgumentException Si las tres monedas no coinciden.
     */
    public static function reversed(string $paymentId, string $receivableId, Money $subtotal, Money $commission, Money $total): self
    {
        return self::withAmounts(\LTPPayments\WooCommerce\Orders\PaymentFactType::Reversed, $paymentId, $receivableId, $subtotal, $commission, $total);
    }
    /** `receivable.expired`: no trae pago ni importes. */
    public static function expired(string $receivableId): self
    {
        return new self(\LTPPayments\WooCommerce\Orders\PaymentFactType::Expired, $receivableId, null, null, null, null);
    }
    /** `receivable.cancelled`: no trae pago ni importes. */
    public static function cancelled(string $receivableId): self
    {
        return new self(\LTPPayments\WooCommerce\Orders\PaymentFactType::Cancelled, $receivableId, null, null, null, null);
    }
    /** `receivable.deletion_scheduled`: no trae pago ni importes. */
    public static function deletionScheduled(string $receivableId): self
    {
        return new self(\LTPPayments\WooCommerce\Orders\PaymentFactType::DeletionScheduled, $receivableId, null, null, null, null);
    }
    /** `receivable.deleted`: no trae pago ni importes. */
    public static function deleted(string $receivableId): self
    {
        return new self(\LTPPayments\WooCommerce\Orders\PaymentFactType::Deleted, $receivableId, null, null, null, null);
    }
    public function currency(): ?string
    {
        return $this->subtotal?->currency();
    }
    private static function withAmounts(\LTPPayments\WooCommerce\Orders\PaymentFactType $type, string $paymentId, string $receivableId, Money $subtotal, Money $commission, Money $total): self
    {
        if ($commission->currency() !== $subtotal->currency() || $total->currency() !== $subtotal->currency()) {
            throw new \InvalidArgumentException('subtotal, commission y total deben estar en la misma moneda.');
        }
        return new self($type, $receivableId, $paymentId, $subtotal, $commission, $total);
    }
}
