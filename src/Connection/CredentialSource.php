<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * De dónde salen las credenciales de la tienda (diseño §6.3). La implementación es {@see ConnectSource}, sobre lo
 * que guardó «Conectar con LatinPay».
 *
 * `verification()` es una ADICIÓN a lo pedido en la fase B (`credentials()` y `status()`): tras «Desconectar» la llave
 * privada ya no existe pero los cobros pendientes se siguen verificando con las llaves públicas (§6.5, FL14).
 */
interface CredentialSource
{
    /** Para crear cobros: solo hay credenciales si {@see self::status()} permite cobrar. Sin red. */
    public function credentials(): ?\LTPPayments\WooCommerce\Connection\Credentials;
    /** Para verificar avisos: la identidad y las llaves públicas, si las hay y esta copia del sitio puede usarlas. Sin red. */
    public function verification(): ?\LTPPayments\WooCommerce\Connection\WebhookTrust;
    /** El estado de la conexión con lo guardado. Sin red. */
    public function status(): \LTPPayments\WooCommerce\Connection\ConnectionStatus;
}
