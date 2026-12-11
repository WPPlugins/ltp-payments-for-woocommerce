<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** El estado de la conexión y, si se conoce, cuántos días faltan para que venza la credencial (avisos a 30 y 7 días). */
final readonly class ConnectionStatus
{
    public function __construct(public \LTPPayments\WooCommerce\Connection\ConnectionState $state, public ?int $daysToExpiry = null)
    {
    }
    /** Solo una conexión sana ofrece el método de pago: sin conectar, a reconectar, revocada o en modo seguro, no. */
    public function canCharge(): bool
    {
        return $this->state === \LTPPayments\WooCommerce\Connection\ConnectionState::Connected;
    }
    /** El aviso de vencimiento que toca mostrar (a 30 y a 7 días). Solo una conexión sana lo tiene. */
    public function expiryWarning(): \LTPPayments\WooCommerce\Connection\ExpiryWarning
    {
        return $this->state === \LTPPayments\WooCommerce\Connection\ConnectionState::Connected ? \LTPPayments\WooCommerce\Connection\ExpiryWarning::forDays($this->daysToExpiry) : \LTPPayments\WooCommerce\Connection\ExpiryWarning::None;
    }
}
