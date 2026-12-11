<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Support\RuntimeSupport;
/**
 * {@see WebhookKeyStore} en memoria. SOLO para pruebas o un proceso de larga vida.
 *
 * Igual que {@see InMemoryNonceStore}, se NIEGA a construirse bajo php-fpm, Apache o el servidor integrado: ahí la memoria se borra
 * en cada petición, así que {@see CheckoutKeyResolver} no recordaría su límite de frecuencia (cada aviso con un `kid` nuevo
 * llamaría a Core) ni la edad de la lista (nunca la refrescaría). En un CMS usa su almacén de opciones.
 */
final class InMemoryWebhookKeyStore implements WebhookKeyStore
{
    private ?string $state = null;
    /** @throws InvalidConfigError Si el SAPI descarta la memoria entre peticiones (php-fpm, Apache, `php -S`). */
    public function __construct()
    {
        if (RuntimeSupport::keepsNoStateBetweenRequests()) {
            throw new InvalidConfigError('InMemoryWebhookKeyStore no sirve bajo ' . \PHP_SAPI . ': la memoria se borra en cada petición y el límite de refresco de llaves ' . 'no se recordaría. Usa el almacén de opciones de tu CMS o tu propio WebhookKeyStore persistente.');
        }
    }
    public function load(): ?string
    {
        return $this->state;
    }
    public function save(string $state): void
    {
        $this->state = $state;
    }
}
