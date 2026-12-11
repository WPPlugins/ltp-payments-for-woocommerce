<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\KeyResolver;
/**
 * EL PUNTO DE ENCHUFE de las llaves públicas de LatinPay para verificar webhooks (P1/FL17).
 *
 * En producción es {@see CheckoutWebhookKeys} (el `CheckoutKeyResolver` del SDK sobre las llaves del canje, con relectura
 * bajo demanda de `GET /api/checkout/v1/signing-keys`); {@see StoredWebhookKeys} (solo lo guardado, sin red) queda como valor
 * por omisión y para pruebas. El verificador ({@see SdkEventVerifier}) solo pide un `KeyResolver` a este proveedor.
 */
interface WebhookKeyProvider
{
    /** El resolutor de llaves para verificar los avisos de esta tienda. */
    public function resolverFor(\LTPPayments\WooCommerce\Connection\WebhookTrust $trust): KeyResolver;
}
