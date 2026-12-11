<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Authentication\KeyStore;
/**
 * Lo que hace falta para crear cobros y verificar avisos: la identidad de la tienda en LatinPay (de «Conectar»).
 *
 * La llave privada es un manejador (`KeyStore` del SDK), no el texto: el SDK la pide solo al firmar. Este valor no lleva
 * nunca la llave en claro, así que un volcado accidental no la muestra.
 */
final readonly class Credentials
{
    /**
     * @param string $baseUrl La URL de Core (`api_base_url` del canje). Con `https` salvo en modo desarrollo.
     * @param array<string, string> $publicKeys Llaves públicas de LatinPay: `kid` → PEM SPKI.
     * @param string|null $siteUrl El `site_url` de la conexión (modo seguro si cambia).
     * @param \DateTimeImmutable|null $expiresAt Cuándo vence la credencial, si se conoce.
     * @param bool $allowInsecureHttp `true` solo en modo desarrollo ({@see PortalEndpoints}): un Core local por `http`.
     */
    public function __construct(public string $clientId, public string $baseUrl, public KeyStore $privateKey, public string $merchantId, public string $endpointId, public array $publicKeys, public ?string $siteUrl = null, public ?\DateTimeImmutable $expiresAt = null, public bool $allowInsecureHttp = \false)
    {
    }
    public function trust(): \LTPPayments\WooCommerce\Connection\WebhookTrust
    {
        return new \LTPPayments\WooCommerce\Connection\WebhookTrust($this->merchantId, $this->endpointId, $this->publicKeys);
    }
}
