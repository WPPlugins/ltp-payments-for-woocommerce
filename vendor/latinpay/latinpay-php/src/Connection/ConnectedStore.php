<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Connection;

use LTPPaymentsVendor\LatinPay\Authentication\Ed25519KeyPair;
use LTPPaymentsVendor\LatinPay\Webhooks\WebhookSigningKey;
/**
 * La tienda ya conectada (respuesta 200 del canje, spec/behavior/08-conexion.md, §4) y el par de llaves que generó el SDK.
 *
 * Guarda los cinco valores y la privada (cifrada o en un gestor de secretos: se exporta con `keyPair->privateKeyPem()`); con
 * ellos se arma el {@see \LatinPay\CheckoutClient} (`clientId`, `apiBaseUrl`, la llave) y el verificador de webhooks
 * (`merchantId`, `webhookId` como `endpoint_id`, y `webhookSigningKeys` como llaves iniciales del
 * {@see \LatinPay\Webhooks\CheckoutKeyResolver}). Si la tienda ya estaba conectada con el mismo `site_url`, la credencial
 * anterior quedó revocada.
 */
final readonly class ConnectedStore
{
    /**
     * @param list<string> $scopes
     * @param list<WebhookSigningKey> $webhookSigningKeys
     */
    public function __construct(
        /** El `X-LP-Key-Id` de la tienda (`<client_code>-S<8 base32>`). */
        public string $clientId,
        public string $merchantId,
        /** El `endpoint_id` del webhook de la tienda en Core. */
        public string $webhookId,
        /** La URL base de Core para el {@see \LatinPay\CheckoutClient}. */
        public string $apiBaseUrl,
        public array $scopes,
        /** La huella que registró el Portal; el SDK comprobó que es la de `keyPair`. */
        public string $publicKeyFingerprint,
        public Ed25519KeyPair $keyPair,
        /**
         * Las públicas con las que LatinPay firma los webhooks del comercio, del canje. Puede venir vacía (Core no respondió):
         * el {@see \LatinPay\Webhooks\CheckoutKeyResolver} las pide ante el primer aviso.
         */
        public array $webhookSigningKeys = []
    )
    {
    }
    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId, 'merchantId' => $this->merchantId, 'webhookId' => $this->webhookId, 'apiBaseUrl' => $this->apiBaseUrl, 'scopes' => $this->scopes, 'publicKeyFingerprint' => $this->publicKeyFingerprint, 'keyPair' => $this->keyPair->__debugInfo(), 'webhookSigningKeys' => array_map(static fn(WebhookSigningKey $key): string => $key->kid, $this->webhookSigningKeys)];
    }
}
