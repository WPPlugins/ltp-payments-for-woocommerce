<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Support\RuntimeSupport;
/**
 * {@see EventStore} en memoria. SOLO para pruebas o para un único proceso de larga vida.
 *
 * Igual que {@see InMemoryNonceStore}, se NIEGA a construirse bajo php-fpm, Apache o el servidor integrado: ahí la memoria se borra en
 * cada petición y la deduplicación por `X-LatinPay-Event-Id` no funcionaría. En producción usa {@see PdoEventStore} o el tuyo.
 */
final class InMemoryEventStore implements EventStore
{
    /** @var array<string, true> */
    private array $processed = [];
    /** @throws InvalidConfigError Si el SAPI descarta la memoria entre peticiones (php-fpm, Apache, `php -S`). */
    public function __construct()
    {
        if (RuntimeSupport::keepsNoStateBetweenRequests()) {
            throw new InvalidConfigError('InMemoryEventStore no protege nada bajo ' . \PHP_SAPI . ': la memoria se borra en cada petición y los avisos ' . 'duplicados no se detectarían. Usa PdoEventStore o tu propio EventStore persistente.');
        }
    }
    public function has(string $eventId): bool
    {
        return isset($this->processed[$eventId]);
    }
    public function markProcessed(string $eventId): void
    {
        $this->processed[$eventId] = \true;
    }
}
