<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

/**
 * De dónde saca {@see CheckoutKeyResolver} la lista vigente de llaves de webhook. La implementa
 * {@see \LatinPay\CheckoutClient} (`GET /api/checkout/v1/signing-keys`); los webhooks no dependen del cliente de la API.
 */
interface WebhookKeySource
{
    /**
     * @return list<WebhookSigningKey>
     * @throws \LatinPay\Errors\LatinPayError Si Core no responde o responde un error.
     */
    public function webhookSigningKeys(): array;
}
