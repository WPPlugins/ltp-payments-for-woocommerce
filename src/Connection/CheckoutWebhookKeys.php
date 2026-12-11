<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\CheckoutKeyResolver;
use LTPPaymentsVendor\LatinPay\Webhooks\KeyResolver;
use LTPPaymentsVendor\LatinPay\Webhooks\WebhookKeySource;
use LTPPaymentsVendor\LatinPay\Webhooks\WebhookSigningKey;
/**
 * El {@see WebhookKeyProvider} de una tienda conectada: el `CheckoutKeyResolver` del SDK (P1/FL17).
 *
 * Empieza con las llaves de la {@see WebhookTrust} (las del canje de «Conectar» y, en modo desarrollo, las de
 * {@see LatinPayKeys}). Ante un `kid` desconocido —LatinPay rotó su llave— pide las vigentes a Core con la credencial de la
 * tienda (`GET /api/checkout/v1/signing-keys`), solo bajo demanda, con límite de frecuencia y caché negativa (lo hace el SDK).
 * Sin credencial utilizable (desconectada, revocada, modo seguro) no se pide nada: se verifica con lo que ya se conoce.
 */
final class CheckoutWebhookKeys implements \LTPPayments\WooCommerce\Connection\WebhookKeyProvider
{
    /**
     * @param \Closure(Credentials): WebhookKeySource $clientFactory El cliente «Solo cobros» del SDK para esa credencial.
     */
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\CredentialSource $source, private readonly \LTPPayments\WooCommerce\Connection\OptionStore $options, private readonly \Closure $clientFactory, private readonly \LTPPayments\WooCommerce\Connection\Clock $clock = new \LTPPayments\WooCommerce\Connection\SystemClock())
    {
    }
    public function resolverFor(\LTPPayments\WooCommerce\Connection\WebhookTrust $trust): KeyResolver
    {
        $initial = [];
        foreach ($trust->publicKeys as $kid => $pem) {
            $initial[] = new WebhookSigningKey((string) $kid, $pem);
        }
        $kids = array_map('strval', array_keys($trust->publicKeys));
        sort($kids);
        $scope = hash('sha256', $trust->merchantId . "\n" . $trust->endpointId . "\n" . implode("\n", $kids));
        return new CheckoutKeyResolver(new class($this->source, $this->clientFactory) implements WebhookKeySource
        {
            public function __construct(private readonly \LTPPayments\WooCommerce\Connection\CredentialSource $source, private readonly \Closure $clientFactory)
            {
            }
            public function webhookSigningKeys(): array
            {
                $credentials = $this->source->credentials();
                if ($credentials === null) {
                    return [];
                }
                /** @var WebhookKeySource $client */
                $client = ($this->clientFactory)($credentials);
                return $client->webhookSigningKeys();
            }
        }, new \LTPPayments\WooCommerce\Connection\OptionWebhookKeyStore($this->options, $scope), $initial, new \LTPPayments\WooCommerce\Connection\SdkClock($this->clock));
    }
}
