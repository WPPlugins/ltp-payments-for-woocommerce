<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\Events\WebhookEventFactory;
use LTPPaymentsVendor\LatinPay\Webhooks\VerificationResult;
use LTPPaymentsVendor\LatinPay\Webhooks\VerifierConfig;
use LTPPaymentsVendor\LatinPay\Webhooks\WebhookVerifier;
use LTPPayments\WooCommerce\Money\InvalidMoney;
/**
 * El {@see EventVerifier} del plugin: envuelve al `WebhookVerifier` del SDK, con las llaves públicas y la identidad de la
 * tienda, y convierte su resultado a los tipos del plugin.
 *
 *  - Las llaves públicas las da un {@see WebhookKeyProvider} (el punto de enchufe del resolutor P1 del SDK).
 *  - Solo firma v4 (`allowV3 = false`, FL2). El `endpoint_id` y el `merchant_id` son los CONFIGURADOS, no los de las cabeceras.
 *  - El código HTTP lo dicta el SDK (`suggestedHttpStatus()`): este adaptador NO escribe un mapeo propio (FL3).
 *  - Nunca lanza: un fallo propio (base de datos caída, llave mal guardada) se convierte en 503, que Core reintenta. Jamás
 *    se devuelve un 4xx que el SDK no haya dictado.
 *  - Sin conexión (nada que verificar), responde 200 y el aviso se ignora: un 4xx es terminal en Core y alerta a operaciones
 *    (§6.5). El motivo queda en `reason` para el registro, nunca para quien llama.
 */
final class SdkEventVerifier implements \LTPPayments\WooCommerce\Connection\EventVerifier
{
    public const REASON_NOT_CONNECTED = 'not_connected';
    public const REASON_UNREADABLE_EVENT = 'unreadable_event';
    public const REASON_INTERNAL_ERROR = 'internal_error';
    public function __construct(private readonly ?\LTPPayments\WooCommerce\Connection\WebhookTrust $trust, private readonly \LTPPayments\WooCommerce\Connection\NonceRegistry $nonces, private readonly \LTPPayments\WooCommerce\Connection\ProcessedEvents $events, private readonly ?\LTPPayments\WooCommerce\Connection\Clock $clock = null, private readonly \LTPPayments\WooCommerce\Connection\EventTranslator $translator = new \LTPPayments\WooCommerce\Connection\EventTranslator(), private readonly \LTPPayments\WooCommerce\Connection\WebhookKeyProvider $keys = new \LTPPayments\WooCommerce\Connection\StoredWebhookKeys())
    {
    }
    public function verify(array $headers, string $rawBody): \LTPPayments\WooCommerce\Connection\WebhookVerdict
    {
        if ($this->trust === null) {
            return new \LTPPayments\WooCommerce\Connection\WebhookVerdict(\false, 200, self::REASON_NOT_CONNECTED);
        }
        try {
            $result = $this->verifier($this->trust)->verify($headers, $rawBody);
            return $this->verdict($result);
        } catch (InvalidMoney) {
            return new \LTPPayments\WooCommerce\Connection\WebhookVerdict(\false, 503, self::REASON_UNREADABLE_EVENT);
        } catch (\Throwable) {
            // Incluye `InvalidKeyError` (una llave pública guardada que no es un PEM válido) y fallos de la base de datos.
            return new \LTPPayments\WooCommerce\Connection\WebhookVerdict(\false, 503, self::REASON_INTERNAL_ERROR);
        }
    }
    private function verifier(\LTPPayments\WooCommerce\Connection\WebhookTrust $trust): WebhookVerifier
    {
        $config = new VerifierConfig(merchantId: $trust->merchantId, endpointId: $trust->endpointId, keyResolver: $this->keys->resolverFor($trust), nonceStore: new \LTPPayments\WooCommerce\Connection\SdkNonceStore($this->nonces), eventStore: new \LTPPayments\WooCommerce\Connection\SdkEventStore($this->events), allowV3: \false, clock: $this->clock !== null ? new \LTPPayments\WooCommerce\Connection\SdkClock($this->clock) : new \LTPPaymentsVendor\LatinPay\Support\SystemClock());
        return new WebhookVerifier($config);
    }
    private function verdict(VerificationResult $result): \LTPPayments\WooCommerce\Connection\WebhookVerdict
    {
        $reason = $result->outcome->value;
        $status = $result->suggestedHttpStatus();
        if (!$result->isOk() || $result->event === null) {
            return new \LTPPayments\WooCommerce\Connection\WebhookVerdict(\false, $status, $reason);
        }
        return new \LTPPayments\WooCommerce\Connection\WebhookVerdict(\true, $status, $reason, $this->translator->translate($result->event));
    }
    public function parseStored(string $eventType, string $eventId, string $rawBody): ?\LTPPayments\WooCommerce\Connection\IncomingEvent
    {
        try {
            if (!str_starts_with(ltrim($rawBody, " \t\n\r"), '{')) {
                return null;
            }
            $decoded = json_decode($rawBody, \true, 512, \JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                return null;
            }
            $payload = [];
            foreach ($decoded as $key => $value) {
                $payload[(string) $key] = $value;
            }
            $sdkEvent = WebhookEventFactory::create($eventType, $eventId, $payload);
            return $this->translator->translate($sdkEvent);
        } catch (\Throwable) {
            return null;
        }
    }
}
