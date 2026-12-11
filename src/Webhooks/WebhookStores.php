<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/** Los almacenes de `Webhooks` sobre la base de datos del sitio, juntos para cablearlos (`Connection` usa dos de ellos). */
final readonly class WebhookStores
{
    public function __construct(public \LTPPayments\WooCommerce\Webhooks\DatabaseNonceStore $nonces, public \LTPPayments\WooCommerce\Webhooks\DatabaseEventStore $events, public \LTPPayments\WooCommerce\Webhooks\DatabasePaymentLedger $ledger)
    {
    }
}
