<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\KeyResolver;
/**
 * El {@see WebhookKeyProvider} de hoy: solo las llaves que trae la {@see WebhookTrust} (guardadas en la conexión y, en modo
 * desarrollo, las de `LATINPAY_DEV_WEBHOOK_PUBLIC_KEYS`). No sale a la red. En producción se usa {@see CheckoutWebhookKeys}.
 */
final class StoredWebhookKeys implements \LTPPayments\WooCommerce\Connection\WebhookKeyProvider
{
    public function resolverFor(\LTPPayments\WooCommerce\Connection\WebhookTrust $trust): KeyResolver
    {
        return new \LTPPayments\WooCommerce\Connection\StoredKeyResolver($trust->publicKeys);
    }
}
