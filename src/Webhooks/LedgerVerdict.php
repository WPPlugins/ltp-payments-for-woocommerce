<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/** El resultado de consultar las reglas del libro de pagos para un aviso. */
final readonly class LedgerVerdict
{
    /**
     * @param LedgerAction $action Qué hacer con el pedido.
     * @param LedgerEntry|null $record El estado que hay que guardar en el libro, o `null` si no cambia.
     * @param bool $noteForOrder `true` si hay que dejar una nota informativa en el pedido (el pago llegó tras su reversa).
     */
    public function __construct(public \LTPPayments\WooCommerce\Webhooks\LedgerAction $action, public ?\LTPPayments\WooCommerce\Webhooks\LedgerEntry $record, public bool $noteForOrder = \false)
    {
    }
}
