<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

/**
 * Recuerda los nonces ya recibidos para rechazar repeticiones.
 *
 * `reserve` debe ser ATÓMICA: dos avisos con el mismo nonce que lleguen a la vez no pueden pasar los dos. Con varios
 * procesos o servidores, la implementación necesita un almacén compartido (base de datos, Redis…); la versión en memoria
 * solo sirve para pruebas o para un único proceso.
 */
interface NonceStore
{
    /**
     * Reserva el nonce durante `$ttlSeconds`.
     *
     * @return bool `true` si se reservó ahora; `false` si ya estaba reservado.
     */
    public function reserve(string $scope, string $nonce, int $ttlSeconds): bool;
}
