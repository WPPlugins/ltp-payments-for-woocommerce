<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Support\Clock;
use LTPPaymentsVendor\LatinPay\Support\SystemClock;
/**
 * El {@see KeyResolver} de una tienda conectada con «Solo cobros» (spec/behavior/05-webhooks.md, «Llaves de una tienda
 * conectada»).
 *
 * Empieza con las llaves del canje (`ConnectedStore::$webhookSigningKeys`) y las guarda en un {@see WebhookKeyStore}. Ante un
 * `kid` que no conoce —LatinPay rotó su llave— pide la lista vigente a Core con la credencial de la tienda
 * (`GET /api/checkout/v1/signing-keys`: el {@see WebhookKeySource} es el {@see \LatinPay\CheckoutClient} de la tienda).
 * **Solo bajo demanda, nunca por cron** (decisión FL17), y acotado:
 *
 *   - **Límite de frecuencia**: como mucho una petición cada `$minRefreshSeconds` (60 s por defecto), para todos los `kid`.
 *   - **Caché negativa**: un `kid` que Core tampoco conoce no se vuelve a preguntar en `$unknownKidTtlSeconds` (10 min); se
 *     recuerdan hasta 32, y el más viejo se olvida.
 *   - **Edad máxima de la lista**: pasados `$maxKeyAgeSeconds` (24 h) desde que se obtuvo, se pide de nuevo aunque el `kid`
 *     sea conocido (también bajo demanda y con el mismo límite de frecuencia), para enterarse de una llave retirada.
 *
 * Solo se devuelve una llave **vigente** ({@see WebhookSigningKey::isUsableAt()}): `status` `active` o `retiring`,
 * `not_before` ya alcanzado y `expires_at` no alcanzado. Una llave vencida cuenta como desconocida.
 *
 * Mientras tanto el `kid` es desconocido y el aviso da `unknown_key_id` (503): LatinPay lo reintenta. Si Core no responde o
 * responde un error, tampoco se lanza nada: se sigue con la lista guardada (sus llaves vigentes siguen valiendo, las vencidas
 * no) y se vuelve a intentar tras el límite. Lo que sí se PROPAGA es un fallo del almacén.
 */
final class CheckoutKeyResolver implements KeyResolver
{
    private const STATE_VERSION = 1;
    private const MAX_UNKNOWN = 32;
    /**
     * @param list<WebhookSigningKey> $initialKeys Las del canje; se usan si el almacén está vacío.
     * @throws InvalidConfigError Si un intervalo no es positivo.
     */
    public function __construct(
        private readonly WebhookKeySource $source,
        private readonly WebhookKeyStore $store,
        private readonly array $initialKeys = [],
        private readonly Clock $clock = new SystemClock(),
        private readonly int $minRefreshSeconds = 60,
        private readonly int $unknownKidTtlSeconds = 600,
        /** Edad máxima de la lista guardada: superada, se refresca aunque el `kid` sea conocido. */
        private readonly int $maxKeyAgeSeconds = 86400
    )
    {
        if ($minRefreshSeconds < 1 || $unknownKidTtlSeconds < 1 || $maxKeyAgeSeconds < 1) {
            throw new InvalidConfigError('Los intervalos de refresco de llaves deben ser de al menos 1 segundo.');
        }
    }
    /** @phpstan-impure Depende del reloj y del almacén, y puede llamar a Core. */
    public function publicKeyFor(string $kid): ?string
    {
        $now = $this->clock->now();
        $state = $this->load();
        if ($state['listed_at'] === null && $state['keys'] !== []) {
            // Una lista sin fecha (las del canje o lo guardado por una versión anterior): su edad empieza a contar ahora.
            $state['listed_at'] = $now;
            $this->save($state);
        }
        $pem = $this->find($state['keys'], $kid, $now);
        $stale = $state['listed_at'] !== null && $now - $state['listed_at'] >= $this->maxKeyAgeSeconds;
        if ($pem !== null && !$stale) {
            return $pem;
        }
        if ($pem === null && ($state['unknown'][$kid] ?? 0) > $now) {
            return null;
        }
        if ($state['fetched_at'] !== null && $now - $state['fetched_at'] < $this->minRefreshSeconds) {
            // Lista vieja pero dentro del límite: sigue sirviendo sus llaves vigentes.
            return $pem;
        }
        // Se anota ANTES de pedir: si Core no responde, el siguiente aviso tampoco lo martilla.
        $state['fetched_at'] = $now;
        $this->save($state);
        try {
            $fetched = $this->source->webhookSigningKeys();
        } catch (LatinPayError) {
            // Sin perder pagos: lo guardado sigue valiendo, pero solo sus llaves vigentes (find() ya descartó las vencidas).
            return $pem;
        }
        // Mientras se esperaba a Core otro proceso pudo escribir (sus llaves, su caché negativa): se parte de lo último
        // guardado en vez de pisarlo con lo leído al principio. El almacén no es atómico; esto solo achica la ventana.
        $latest = $this->load();
        $state = ['keys' => $latest['keys'], 'listed_at' => $latest['listed_at'] ?? $state['listed_at'], 'fetched_at' => max($now, $latest['fetched_at'] ?? $now), 'unknown' => $latest['unknown']];
        if ($fetched !== []) {
            $state['keys'] = $fetched;
            $state['listed_at'] = $now;
        }
        $pem = $this->find($state['keys'], $kid, $now);
        $state['unknown'] = array_filter($state['unknown'], static fn(int $until): bool => $until > $now);
        if ($pem === null) {
            $state['unknown'][$kid] = $now + $this->unknownKidTtlSeconds;
            asort($state['unknown']);
            $state['unknown'] = array_slice($state['unknown'], -self::MAX_UNKNOWN, null, \true);
        } else {
            unset($state['unknown'][$kid]);
        }
        $this->save($state);
        return $pem;
    }
    /**
     * Las llaves que conoce ahora (para mostrarlas en la configuración de la tienda).
     *
     * @return list<WebhookSigningKey>
     */
    public function knownKeys(): array
    {
        return $this->load()['keys'];
    }
    /**
     * La pública del `kid`, solo si está vigente en `$now` (status, `not_before`, `expires_at`).
     *
     * @param list<WebhookSigningKey> $keys
     */
    private function find(array $keys, string $kid, int $now): ?string
    {
        foreach ($keys as $key) {
            if (hash_equals($key->kid, $kid) && $key->isUsableAt($now)) {
                return $key->publicKeyPem;
            }
        }
        return null;
    }
    /**
     * Lo guardado; un texto que no se entiende cuenta como vacío.
     *
     * @return array{keys: list<WebhookSigningKey>, listed_at: ?int, fetched_at: ?int, unknown: array<string, int>}
     */
    private function load(): array
    {
        $raw = $this->store->load();
        $data = null;
        if ($raw !== null) {
            try {
                $data = json_decode($raw, \true, 16, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $data = null;
            }
        }
        if (!is_array($data) || ($data['v'] ?? null) !== self::STATE_VERSION) {
            return ['keys' => $this->initialKeys, 'listed_at' => null, 'fetched_at' => null, 'unknown' => []];
        }
        $keys = WebhookSigningKey::listFromArray($data['keys'] ?? null);
        $unknown = [];
        foreach (is_array($data['unknown'] ?? null) ? $data['unknown'] : [] as $kid => $until) {
            if (is_string($kid) && is_int($until)) {
                $unknown[$kid] = $until;
            }
        }
        return [
            'keys' => $keys !== [] ? $keys : $this->initialKeys,
            // Sin llaves guardadas se usan las del canje, cuya edad no se conoce: cuenta desde ahora.
            'listed_at' => $keys !== [] && is_int($data['listed_at'] ?? null) ? $data['listed_at'] : null,
            'fetched_at' => is_int($data['fetched_at'] ?? null) ? $data['fetched_at'] : null,
            'unknown' => $unknown,
        ];
    }
    /** @param array{keys: list<WebhookSigningKey>, listed_at: ?int, fetched_at: ?int, unknown: array<string, int>} $state */
    private function save(array $state): void
    {
        $this->store->save(json_encode([
            'v' => self::STATE_VERSION,
            'keys' => array_map(static fn(WebhookSigningKey $key): array => $key->toArray(), $state['keys']),
            'listed_at' => $state['listed_at'],
            'fetched_at' => $state['fetched_at'],
            // Un objeto aunque esté vacío, para que se lea igual.
            'unknown' => (object) $state['unknown'],
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }
}
