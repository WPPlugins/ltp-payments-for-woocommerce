<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * La fuente de credenciales: la conexión que guardó «Conectar con LatinPay» ({@see ConnectFlow}, diseño §6.2 y §6.3). Lee el
 * registro y la llave cifrada; nunca sale a la red.
 *
 * Las llaves públicas de LatinPay con las que se verifican los avisos no vienen en el canje (P1): se suman las guardadas en el
 * registro y las que da {@see LatinPayKeys} en el momento de verificar, así una versión del plugin con llaves nuevas no
 * obliga a reconectar.
 */
final class ConnectSource implements \LTPPayments\WooCommerce\Connection\CredentialSource
{
    /**
     * @param \Closure(): string $currentSiteUrl La dirección del sitio ahora (`home_url()` en WordPress).
     * @param \Closure(): array<string, string> $latinPayKeys Las llaves públicas de LatinPay conocidas por esta versión.
     * @param bool $allowInsecureHttp `true` solo en modo desarrollo ({@see PortalEndpoints}): un Core local por `http`.
     */
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\ConnectionStore $store, private readonly \LTPPayments\WooCommerce\Connection\EncryptedKeyStore $keys, private readonly \LTPPayments\WooCommerce\Connection\Clock $clock, private readonly \Closure $currentSiteUrl, private readonly ?\Closure $latinPayKeys = null, private readonly bool $allowInsecureHttp = \false, private readonly \LTPPayments\WooCommerce\Connection\StatusEvaluator $evaluator = new \LTPPayments\WooCommerce\Connection\StatusEvaluator())
    {
    }
    public function status(): \LTPPayments\WooCommerce\Connection\ConnectionStatus
    {
        return $this->evaluator->evaluate($this->facts($this->store->read()));
    }
    public function credentials(): ?\LTPPayments\WooCommerce\Connection\Credentials
    {
        $connection = $this->store->read();
        if ($connection === null || !$this->evaluator->evaluate($this->facts($connection))->canCharge()) {
            return null;
        }
        return new \LTPPayments\WooCommerce\Connection\Credentials($connection->clientId, $connection->baseUrl, $this->keys, $connection->merchantId, $connection->endpointId, $this->publicKeys($connection), $connection->siteUrl, $connection->expiresAtDate(), $this->allowInsecureHttp);
    }
    public function verification(): ?\LTPPayments\WooCommerce\Connection\WebhookTrust
    {
        $connection = $this->store->read();
        // En modo seguro (otra dirección) esta copia NO procesa avisos: no son para ella. Desconectada, revocada o con la
        // llave ilegible SÍ verifica: la llave privada no interviene y los cobros pendientes siguen su curso (§6.5).
        if ($connection === null || !\LTPPayments\WooCommerce\Connection\SiteUrl::same($connection->siteUrl, ($this->currentSiteUrl)())) {
            return null;
        }
        return new \LTPPayments\WooCommerce\Connection\WebhookTrust($connection->merchantId, $connection->endpointId, $this->publicKeys($connection));
    }
    /** @return array<string, string> Las guardadas y, para los `kid` que no estén, las de esta versión del plugin. */
    private function publicKeys(\LTPPayments\WooCommerce\Connection\StoredConnection $connection): array
    {
        $keys = $connection->publicKeys;
        foreach ($this->latinPayKeys !== null ? ($this->latinPayKeys)() : [] as $kid => $pem) {
            $keys[$kid] ??= $pem;
        }
        return $keys;
    }
    private function facts(?\LTPPayments\WooCommerce\Connection\StoredConnection $connection): \LTPPayments\WooCommerce\Connection\ConnectionFacts
    {
        return new \LTPPayments\WooCommerce\Connection\ConnectionFacts(hasRecord: $connection !== null, disconnected: $connection?->disconnected ?? \false, revoked: $connection?->revoked ?? \false, key: $this->keys->state(), storedSiteUrl: $connection?->siteUrl, currentSiteUrl: ($this->currentSiteUrl)(), expiresAt: $connection?->expiresAtDate(), now: $this->clock->now(), needsReconnect: $connection?->needsReconnect ?? \false, webhookVerified: $connection?->webhookVerified ?? \false);
    }
}
