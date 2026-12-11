<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Lee y escribe el registro de la conexión ({@see StoredConnection}) en una opción. La llave privada NO está aquí. */
final class ConnectionStore
{
    public const OPTION = 'ltp_payments_connection';
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\OptionStore $options)
    {
    }
    public function read(): ?\LTPPayments\WooCommerce\Connection\StoredConnection
    {
        return \LTPPayments\WooCommerce\Connection\StoredConnection::fromArray($this->options->get(self::OPTION));
    }
    public function write(\LTPPayments\WooCommerce\Connection\StoredConnection $connection): void
    {
        $this->options->set(self::OPTION, $connection->toArray());
    }
    /** `store.credential_revoked`: la credencial ya no sirve. Los cobros pendientes se siguen verificando. */
    public function markRevoked(): void
    {
        $connection = $this->read();
        if ($connection !== null) {
            $this->write($connection->with(revoked: \true));
        }
    }
    /**
     * Core rechazó la credencial al crear un cobro (40, 41 o 46): el método deja de ofrecerse hasta reconectar. Una conexión
     * nueva (que escribe un registro nuevo) borra la marca.
     */
    public function markNeedsReconnect(): void
    {
        $connection = $this->read();
        if ($connection !== null) {
            $this->write($connection->with(needsReconnect: \true));
        }
    }
    /**
     * Llegó el `webhook.test` de esta conexión, con firma v4 válida para su `merchant_id` y su `webhook_id` (FL2, FL16): la
     * tienda pasa de «verificando webhook» a «conectada».
     */
    public function markWebhookVerified(): void
    {
        $connection = $this->read();
        if ($connection !== null && !$connection->webhookVerified) {
            $this->write($connection->with(webhookVerified: \true));
        }
    }
    /** «Desconectar»: queda registrado, para seguir verificando los cobros pendientes, pero ya no cobra. */
    public function markDisconnected(): void
    {
        $connection = $this->read();
        if ($connection !== null) {
            $this->write($connection->with(disconnected: \true));
        }
    }
    public function delete(): void
    {
        $this->options->delete(self::OPTION);
    }
}
