<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\WebhookKeyStore;
/**
 * El {@see WebhookKeyStore} del SDK sobre una opción de WordPress: guarda el estado del `CheckoutKeyResolver` (las llaves
 * públicas vigentes, cuándo se pidieron y los `kid` desconocidos). No hay nada secreto.
 *
 * El estado va atado a un `$scope` (comercio, endpoint y llaves del canje): si la tienda se conecta a otro comercio o el canje
 * trae otras llaves, lo guardado no se usa y el resolutor vuelve a empezar desde las del canje.
 */
final class OptionWebhookKeyStore implements WebhookKeyStore
{
    public const OPTION = 'ltp_payments_webhook_signing_keys';
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\OptionStore $options, private readonly string $scope)
    {
    }
    public function load(): ?string
    {
        $value = $this->options->get(self::OPTION);
        if (!is_array($value) || ($value['scope'] ?? null) !== $this->scope || !is_string($value['state'] ?? null)) {
            return null;
        }
        return $value['state'];
    }
    public function save(string $state): void
    {
        $this->options->set(self::OPTION, ['scope' => $this->scope, 'state' => $state]);
    }
}
