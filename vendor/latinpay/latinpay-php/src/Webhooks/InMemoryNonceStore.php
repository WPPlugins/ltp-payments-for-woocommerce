<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Support\Clock;
use LTPPaymentsVendor\LatinPay\Support\RuntimeSupport;
use LTPPaymentsVendor\LatinPay\Support\SystemClock;
/**
 * {@see NonceStore} en memoria. SOLO para pruebas o para un único proceso de larga vida: con varios procesos no comparte estado.
 *
 * NO protege nada bajo php-fpm, Apache ni el servidor integrado: PHP descarta la memoria en cada petición, así que cada aviso
 * empezaría con el almacén vacío y un aviso repetido volvería a dar `Ok`. Por eso, en esos SAPI, esta clase se NIEGA a construirse
 * (`InvalidConfigError`). En producción usa {@see PdoNonceStore} o tu propio `NonceStore` atómico y compartido (Redis, base de datos).
 */
final class InMemoryNonceStore implements NonceStore
{
    /** @var array<string, int> clave → segundo UNIX en que vence */
    private array $reserved = [];
    /** @throws InvalidConfigError Si el SAPI descarta la memoria entre peticiones (php-fpm, Apache, `php -S`). */
    public function __construct(private readonly Clock $clock = new SystemClock())
    {
        if (RuntimeSupport::keepsNoStateBetweenRequests()) {
            throw new InvalidConfigError('InMemoryNonceStore no protege nada bajo ' . \PHP_SAPI . ': la memoria se borra en cada petición y un aviso ' . 'repetido volvería a aceptarse. Usa PdoNonceStore o tu propio NonceStore atómico y compartido.');
        }
    }
    public function reserve(string $scope, string $nonce, int $ttlSeconds): bool
    {
        $now = $this->clock->now();
        $this->purge($now);
        $key = $scope . "\x00" . $nonce;
        if (isset($this->reserved[$key])) {
            return \false;
        }
        $this->reserved[$key] = $now + $ttlSeconds;
        return \true;
    }
    /** Para las pruebas: ¿está reservado ahora? */
    public function has(string $scope, string $nonce): bool
    {
        $this->purge($this->clock->now());
        return isset($this->reserved[$scope . "\x00" . $nonce]);
    }
    /** Borde inclusivo (spec/behavior/05): la reserva sigue vigente en `reservado_en + ttl` y se libera solo después. */
    private function purge(int $now): void
    {
        foreach ($this->reserved as $key => $expiresAt) {
            if ($expiresAt < $now) {
                unset($this->reserved[$key]);
            }
        }
    }
}
