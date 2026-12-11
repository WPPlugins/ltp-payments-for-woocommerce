<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidKeyError;
use LTPPaymentsVendor\LatinPay\Support\PemKeys;
/**
 * Una llave pública con la que LatinPay firma los webhooks del comercio (spec/behavior/05-webhooks.md, «Llaves de una tienda
 * conectada»). Llega en `webhook_signing_keys` del canje (spec/behavior/08, §4) y en `GET /api/checkout/v1/signing-keys`, con
 * la misma forma:
 *
 *     {"kid", "alg": "ed25519", "status": "active"|"retiring", "public_key_pem", "fingerprint",
 *      "not_before", "expires_at", "signs_webhooks"}
 *
 * Solo se acepta una llave Ed25519 con un PEM SPKI que se pueda leer: una entrada que no lo es se descarta (no hace fallar el
 * canje ni el refresco; si falta la llave, el aviso da `unknown_key_id` y se reintenta).
 */
final readonly class WebhookSigningKey
{
    /** La vigente. */
    public const STATUS_ACTIVE = 'active';
    /** La saliente, aún válida durante la gracia. */
    public const STATUS_RETIRING = 'retiring';
    /** Los únicos `status` con que una llave verifica avisos (spec/behavior/05): cualquier otro valor la deja fuera. */
    private const USABLE_STATUSES = [self::STATUS_ACTIVE, self::STATUS_RETIRING];
    /** Lo que puede traer un `kid` (es el valor de `X-LatinPay-Key-Id`): visibles, sin espacios, hasta 128. */
    private const KID_PATTERN = '/^[\x21-\x7E]{1,128}$/D';
    /** ISO 8601 con fecha, hora y zona (`Z` o `±hh:mm`); fracción de segundo opcional. */
    private const INSTANT_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:?\d{2})$/Di';
    public function __construct(
        public string $kid,
        /** PEM SPKI de Ed25519: lo que devuelve un {@see KeyResolver}. */
        public string $publicKeyPem,
        /** `active` (la vigente) o `retiring` (la saliente, aún válida durante la gracia). Otro valor: no verifica nada. */
        public string $status = self::STATUS_ACTIVE,
        /** `SHA256:` + base64 estándar sin relleno de la pública cruda (para mostrarla), o `null`. */
        public ?string $fingerprint = null,
        /** ISO 8601, o `null`. */
        public ?string $notBefore = null,
        /** ISO 8601, o `null`. */
        public ?string $expiresAt = null,
        /** ¿Es la que firma HOY los avisos del comercio? */
        public bool $signsWebhooks = \false
    )
    {
    }
    /**
     * ¿Sirve para verificar un aviso en el segundo UNIX `$now`? Exige un `status` `active` o `retiring`, que `not_before` (si lo
     * hay) ya haya llegado y que `expires_at` (si lo hay) no haya llegado. Una fecha que no es ISO 8601 deja la llave fuera
     * (falla cerrado: el aviso da `unknown_key_id`, 503, y LatinPay lo reintenta).
     */
    public function isUsableAt(int $now): bool
    {
        if (!in_array($this->status, self::USABLE_STATUSES, \true)) {
            return \false;
        }
        if ($this->notBefore !== null) {
            $notBefore = self::instant($this->notBefore);
            if ($notBefore === null || $now < $notBefore) {
                return \false;
            }
        }
        if ($this->expiresAt !== null) {
            $expiresAt = self::instant($this->expiresAt);
            if ($expiresAt === null || $now >= $expiresAt) {
                return \false;
            }
        }
        return \true;
    }
    /**
     * Una entrada del JSON, o `null` si no es una llave Ed25519 legible.
     */
    public static function fromArray(mixed $entry): ?self
    {
        if (!is_array($entry)) {
            return null;
        }
        $kid = $entry['kid'] ?? null;
        $pem = $entry['public_key_pem'] ?? null;
        if (!is_string($kid) || preg_match(self::KID_PATTERN, $kid) !== 1 || !is_string($pem)) {
            return null;
        }
        if (($entry['alg'] ?? 'ed25519') !== 'ed25519') {
            return null;
        }
        try {
            PemKeys::publicKeyFromSpki($pem);
        } catch (InvalidKeyError) {
            return null;
        }
        return new self($kid, $pem, self::text($entry['status'] ?? null) ?? self::STATUS_ACTIVE, self::text($entry['fingerprint'] ?? null), self::text($entry['not_before'] ?? null), self::text($entry['expires_at'] ?? null), ($entry['signs_webhooks'] ?? \false) === \true);
    }
    /**
     * Las llaves legibles de una lista JSON (las demás se descartan). Algo que no es una lista da `[]`.
     *
     * @return list<self>
     */
    public static function listFromArray(mixed $entries): array
    {
        if (!is_array($entries) || !array_is_list($entries)) {
            return [];
        }
        $keys = [];
        foreach ($entries as $entry) {
            $key = self::fromArray($entry);
            if ($key !== null) {
                $keys[] = $key;
            }
        }
        return $keys;
    }
    /**
     * La forma JSON del contrato (la misma que se recibe).
     *
     * @return array{kid: string, alg: string, status: string, public_key_pem: string, fingerprint: ?string,
     *     not_before: ?string, expires_at: ?string, signs_webhooks: bool}
     */
    public function toArray(): array
    {
        return ['kid' => $this->kid, 'alg' => 'ed25519', 'status' => $this->status, 'public_key_pem' => $this->publicKeyPem, 'fingerprint' => $this->fingerprint, 'not_before' => $this->notBefore, 'expires_at' => $this->expiresAt, 'signs_webhooks' => $this->signsWebhooks];
    }
    /** El segundo UNIX de un instante ISO 8601, o `null` si no lo es. */
    private static function instant(string $value): ?int
    {
        if (preg_match(self::INSTANT_PATTERN, $value) !== 1) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value))->getTimestamp();
        } catch (\Exception) {
            return null;
        }
    }
    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
