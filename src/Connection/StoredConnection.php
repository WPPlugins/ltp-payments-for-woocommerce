<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * El registro de la conexión tal como se guarda: todo lo de «Conectar» MENOS la llave privada (que va aparte y cifrada,
 * en {@see EncryptedKeyStore}). Nada de esto es secreto: son identificadores y llaves públicas.
 */
final readonly class StoredConnection
{
    /**
     * @param string $baseUrl La URL de Core de esta conexión (fija en producción, C6).
     * @param string $siteUrl El `site_url` con el que se conectó (modo seguro si cambia).
     * @param string|null $expiresAt Vencimiento de la credencial en ISO-8601 UTC, si se conoce.
     * @param array<string, string> $publicKeys Llaves públicas de LatinPay: `kid` → PEM SPKI.
     */
    public function __construct(
        public string $clientId,
        public string $merchantId,
        public string $endpointId,
        public string $baseUrl,
        public string $siteUrl,
        public ?string $expiresAt,
        public array $publicKeys,
        public bool $revoked = \false,
        public bool $disconnected = \false,
        /** Core rechazó la credencial al cobrar (códigos 40, 41 o 46): hay que reconectar. Se borra al guardar una conexión nueva. */
        public bool $needsReconnect = \false,
        /** Llegó y se verificó el `webhook.test` de esta conexión (FL16). Una conexión nueva empieza sin él. */
        public bool $webhookVerified = \false
    )
    {
    }
    public function with(?bool $revoked = null, ?bool $disconnected = null, ?bool $needsReconnect = null, ?bool $webhookVerified = null): self
    {
        return new self($this->clientId, $this->merchantId, $this->endpointId, $this->baseUrl, $this->siteUrl, $this->expiresAt, $this->publicKeys, $revoked ?? $this->revoked, $disconnected ?? $this->disconnected, $needsReconnect ?? $this->needsReconnect, $webhookVerified ?? $this->webhookVerified);
    }
    public function expiresAtDate(): ?\DateTimeImmutable
    {
        if ($this->expiresAt === null) {
            return null;
        }
        try {
            return new \DateTimeImmutable($this->expiresAt, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }
    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['client_id' => $this->clientId, 'merchant_id' => $this->merchantId, 'endpoint_id' => $this->endpointId, 'base_url' => $this->baseUrl, 'site_url' => $this->siteUrl, 'expires_at' => $this->expiresAt, 'public_keys' => $this->publicKeys, 'revoked' => $this->revoked, 'disconnected' => $this->disconnected, 'needs_reconnect' => $this->needsReconnect, 'webhook_verified' => $this->webhookVerified];
    }
    /**
     * @param mixed $data Lo leído de la opción; si no tiene la forma esperada se descarta (`null`).
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data)) {
            return null;
        }
        foreach (['client_id', 'merchant_id', 'endpoint_id', 'base_url', 'site_url'] as $field) {
            if (!isset($data[$field]) || !is_string($data[$field]) || $data[$field] === '') {
                return null;
            }
        }
        $expiresAt = $data['expires_at'] ?? null;
        if ($expiresAt !== null && !is_string($expiresAt)) {
            return null;
        }
        $keys = [];
        foreach (is_array($data['public_keys'] ?? null) ? $data['public_keys'] : [] as $kid => $pem) {
            if (is_string($pem) && $pem !== '') {
                $keys[(string) $kid] = $pem;
            }
        }
        return new self($data['client_id'], $data['merchant_id'], $data['endpoint_id'], $data['base_url'], $data['site_url'], $expiresAt, $keys, ($data['revoked'] ?? \false) === \true, ($data['disconnected'] ?? \false) === \true, ($data['needs_reconnect'] ?? \false) === \true, ($data['webhook_verified'] ?? \false) === \true);
    }
}
