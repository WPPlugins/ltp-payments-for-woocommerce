<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Recuerda los nonces de los avisos para rechazar repeticiones. Es el puerto del PLUGIN; {@see SdkNonceStore} lo adapta al
 * `NonceStore` del SDK. La implementación (sobre la base de datos de WordPress) vive en `Webhooks`, dueña de la tabla
 * `ltp_payments_nonces`; esta interfaz está aquí porque solo `Connection` puede importar el SDK (diseño §3).
 */
interface NonceRegistry
{
    /**
     * Reserva el nonce durante `$ttlSeconds`. DEBE ser atómica: dos avisos con el mismo nonce a la vez no pueden pasar los dos.
     *
     * @return bool `true` si se reservó ahora; `false` si ya estaba reservado y vigente. Un nonce vencido se puede reusar.
     */
    public function reserve(string $scope, string $nonce, int $ttlSeconds): bool;
}
