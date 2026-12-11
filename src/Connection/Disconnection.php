<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * «Desconectar» (FL14, diseño §6.5). Es LOCAL: deshabilita el método de pago y borra la llave privada guardada.
 *
 * NO llama a Core: no revoca la credencial ni toca el webhook (el comerciante puede tener su integración con el SDK en otro
 * lado). Revocar es una acción aparte en el Portal. El registro de la conexión queda, con la marca de desconectada, para
 * seguir verificando los cobros pendientes con las llaves públicas hasta que venzan.
 */
final class Disconnection
{
    /** @param (\Closure(): void)|null $disableMethod Deshabilita el método de pago en WooCommerce (lo cablea `Plugin`). */
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\ConnectionStore $store, private readonly \LTPPayments\WooCommerce\Connection\EncryptedKeyStore $keys, private readonly ?\Closure $disableMethod = null)
    {
    }
    public function run(): void
    {
        $this->keys->wipe();
        $this->store->markDisconnected();
        if ($this->disableMethod !== null) {
            ($this->disableMethod)();
        }
    }
}
