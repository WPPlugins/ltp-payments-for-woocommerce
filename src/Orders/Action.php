<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Una acción que {@see Decision} pide sobre un pedido, con su motivo y los datos para el texto de la nota o alerta. */
final readonly class Action
{
    /**
     * @param array<string, string> $data Datos para el texto (`payment_id`, `expected`, `received`…).
     */
    public function __construct(public \LTPPayments\WooCommerce\Orders\ActionType $type, public \LTPPayments\WooCommerce\Orders\ActionReason $reason, public array $data = [])
    {
    }
}
