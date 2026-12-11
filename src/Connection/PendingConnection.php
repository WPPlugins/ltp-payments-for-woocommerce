<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * El estado pendiente de «Conectar» de UN administrador, entre la redirección al Portal y el retorno (spec/behavior/08 §2):
 * el `state`, el `code_verifier` (secreto) y las direcciones exactas que se autorizaron, porque el canje debe repetirlas tal
 * cual. Vive 30 minutos (FL16); el código del Portal vale 10.
 */
final readonly class PendingConnection
{
    public const TTL_SECONDS = 1800;
    public function __construct(
        public string $state,
        #[\SensitiveParameter]
        public string $codeVerifier,
        public \LTPPayments\WooCommerce\Connection\StoreAddresses $addresses,
        /** Segundos UNIX. */
        public int $createdAt
    )
    {
    }
    public function isExpiredAt(\DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() - $this->createdAt >= self::TTL_SECONDS;
    }
    /** Los minutos que le quedan (redondeados hacia arriba), para mostrarlo. */
    public function minutesLeftAt(\DateTimeImmutable $now): int
    {
        return max(0, (int) ceil(($this->createdAt + self::TTL_SECONDS - $now->getTimestamp()) / 60));
    }
    /** @return array<string, string|int> */
    public function toArray(): array
    {
        return ['state' => $this->state, 'code_verifier' => $this->codeVerifier, 'site_url' => $this->addresses->siteUrl, 'home_url' => $this->addresses->homeUrl, 'redirect_uri' => $this->addresses->redirectUri, 'webhook_url' => $this->addresses->webhookUrl, 'platform_version' => $this->addresses->platformVersion, 'created_at' => $this->createdAt];
    }
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_int($data['created_at'] ?? null)) {
            return null;
        }
        foreach (['state', 'code_verifier', 'site_url', 'home_url', 'redirect_uri', 'webhook_url', 'platform_version'] as $field) {
            if (!is_string($data[$field] ?? null) || $data[$field] === '') {
                return null;
            }
        }
        return new self($data['state'], $data['code_verifier'], new \LTPPayments\WooCommerce\Connection\StoreAddresses($data['site_url'], $data['home_url'], $data['redirect_uri'], $data['webhook_url'], $data['platform_version']), $data['created_at']);
    }
    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['state' => $this->state, 'codeVerifier' => '***', 'addresses' => $this->addresses, 'createdAt' => $this->createdAt];
    }
}
