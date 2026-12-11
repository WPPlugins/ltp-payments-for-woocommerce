<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Support\Clock;
use LTPPaymentsVendor\LatinPay\Support\SystemClock;
/**
 * La configuración del {@see WebhookVerifier} (spec/behavior/05-webhooks.md).
 *
 * `$merchantId` y `$endpointId` son LOS TUYOS, de tu configuración: la firma v4 se arma con ellos y no con las
 * cabeceras `X-LatinPay-Merchant-Id` / `-Endpoint-Id` (quien reenvía un aviso ajeno reenvía también sus cabeceras).
 * El `endpointId` se obtiene pidiendo un evento de prueba (`webhook.test`) desde el Portal Comercio.
 */
final readonly class VerifierConfig
{
    public function __construct(
        public string $merchantId,
        public string $endpointId,
        public KeyResolver $keyResolver,
        public NonceStore $nonceStore,
        public ?EventStore $eventStore = null,
        /**
         * v3 está en retiro: por defecto se rechaza. Con `true`, quien quite la cabecera V4 degrada el aviso a v3 (que no ata
         * comercio ni endpoint), y {@see WebhookVerifier} avisa una vez por proceso con `E_USER_DEPRECATED`.
         */
        public bool $allowV3 = \false,
        public int $toleranceSeconds = 300,
        /** El cuerpo debe traer un `merchant_id` igual al configurado. Se desactiva solo para vectores sintéticos. */
        public bool $checkBodyIdentity = \true,
        public Clock $clock = new SystemClock()
    )
    {
    }
}
