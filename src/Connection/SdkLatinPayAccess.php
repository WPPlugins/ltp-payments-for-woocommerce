<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\CheckoutClient;
use LTPPaymentsVendor\LatinPay\ClientConfig;
use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Http\Transport;
use LTPPaymentsVendor\LatinPay\Receivables\CheckoutReceivableRequest;
use LTPPaymentsVendor\LatinPay\Receivables\Currency;
use LTPPaymentsVendor\LatinPay\Receivables\DocumentType;
use LTPPaymentsVendor\LatinPay\Receivables\Payer;
use LTPPayments\WooCommerce\Connection\Outcome\NeedsReconnect;
use LTPPayments\WooCommerce\Connection\Outcome\Unavailable;
/**
 * La implementación real de {@see LatinPayAccess}: arma el cliente y el verificador del SDK a partir de la
 * {@see CredentialSource} y traduce todo a los tipos del plugin. NINGUNA clase del SDK sale de esta carpeta.
 *
 * El SDK se configura con `suppressRuntimeNotices = true` (el aviso de versión de PHP lo muestra `Environment`, que sabe
 * dibujarlo en WordPress) y el verificador con `allowV3 = false` (FL2).
 *
 * El cobro se crea con el cliente «Solo cobros» del SDK ({@see CheckoutClient}): `POST /api/checkout/v1/receivables`, tipo 01
 * sin mora (FL8) y con el cuerpo CERRADO que acepta Core (spec/behavior/08, §5). La comisión la paga el comercio (FL9) y no
 * viaja en el cuerpo: Core rechaza cualquier campo fuera de la lista. La `Idempotency-Key` es obligatoria (FL5).
 */
final class SdkLatinPayAccess implements \LTPPayments\WooCommerce\Connection\LatinPayAccess
{
    /** El plazo de cada petición a Core. El SDK hace un solo intento; vencerlo es un resultado incierto. */
    public const TIMEOUT_SECONDS = 15.0;
    /**
     * @param \Closure(Credentials): Transport $transportFactory Crea el transporte para esas credenciales (el de WordPress;
     *        las pruebas dan uno guionado).
     * @param string $userAgentSuffix Se añade al `User-Agent` (por ejemplo `ltp-payments-for-woocommerce/0.1.0`).
     */
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\CredentialSource $source, private readonly \LTPPayments\WooCommerce\Connection\NonceRegistry $nonces, private readonly \LTPPayments\WooCommerce\Connection\ProcessedEvents $events, private readonly \Closure $transportFactory, private readonly \LTPPayments\WooCommerce\Connection\Clock $clock = new \LTPPayments\WooCommerce\Connection\SystemClock(), private readonly string $userAgentSuffix = '', private readonly \LTPPayments\WooCommerce\Connection\OutcomeTranslator $translator = new \LTPPayments\WooCommerce\Connection\OutcomeTranslator(), private readonly \LTPPayments\WooCommerce\Connection\WebhookKeyProvider $webhookKeys = new \LTPPayments\WooCommerce\Connection\StoredWebhookKeys())
    {
    }
    public function createCharge(\LTPPayments\WooCommerce\Connection\ChargeRequest $request): \LTPPayments\WooCommerce\Connection\ChargeOutcome
    {
        $status = $this->source->status();
        if ($status->state === \LTPPayments\WooCommerce\Connection\ConnectionState::AwaitingWebhook) {
            // Conectada pero sin el `webhook.test` todavía: la credencial sirve, pero no se cobra hasta saber que llegan los avisos.
            return new Unavailable('awaiting_webhook', $request->idempotencyKey);
        }
        if (!$status->canCharge()) {
            // Sin conectar no hay nada que reconectar; en cualquier otro estado la credencial ya no sirve aquí.
            return $status->state === \LTPPayments\WooCommerce\Connection\ConnectionState::NotConnected ? new Unavailable('not_connected', $request->idempotencyKey) : new NeedsReconnect('local_' . $status->state->value);
        }
        $credentials = $this->source->credentials();
        if ($credentials === null) {
            return new Unavailable('not_connected', $request->idempotencyKey);
        }
        try {
            $client = self::client($credentials, ($this->transportFactory)($credentials), $this->userAgentSuffix);
            $receivable = $client->createReceivable($this->toSdkRequest($request), $request->idempotencyKey);
            return $this->translator->fromReceivable($receivable);
        } catch (LatinPayError $error) {
            return $this->translator->fromError($error);
        } catch (\ValueError) {
            // Una moneda o un tipo de documento que el SDK no conoce: no se pudo armar la petición, no se envió nada.
            return new Unavailable('invalid_request', $request->idempotencyKey);
        }
    }
    /**
     * El cliente «Solo cobros» del SDK para esa credencial: crea los cobros y da las llaves de webhook vigentes
     * ({@see CheckoutWebhookKeys}).
     *
     * @throws LatinPayError Si la configuración no es válida.
     */
    public static function client(\LTPPayments\WooCommerce\Connection\Credentials $credentials, Transport $transport, string $userAgentSuffix = ''): CheckoutClient
    {
        $arguments = ['clientId' => $credentials->clientId, 'baseUrl' => $credentials->baseUrl, 'key' => $credentials->privateKey, 'timeoutSeconds' => self::TIMEOUT_SECONDS, 'transport' => $transport, 'userAgentSuffix' => $userAgentSuffix, 'suppressRuntimeNotices' => \true];
        // `http` fuera de loopback SOLO en modo desarrollo ({@see PortalEndpoints}); en producción ni se nombra la opción.
        if ($credentials->allowInsecureHttp) {
            $arguments['allowInsecureHttp'] = \true;
        }
        return new CheckoutClient(new ClientConfig(...$arguments));
    }
    public function verifier(): \LTPPayments\WooCommerce\Connection\EventVerifier
    {
        return new \LTPPayments\WooCommerce\Connection\SdkEventVerifier($this->source->verification(), $this->nonces, $this->events, $this->clock, keys: $this->webhookKeys);
    }
    public function status(): \LTPPayments\WooCommerce\Connection\ConnectionStatus
    {
        return $this->source->status();
    }
    /**
     * El PUNTO AISLADO donde el cuerpo del plugin se convierte en la petición «Solo cobros» del SDK. El SDK no expone tipo de
     * código, mora ni comisión: solo tipo 01 (FL8).
     *
     * @throws \ValueError Si la moneda o el tipo de documento no existen en el SDK.
     */
    private function toSdkRequest(\LTPPayments\WooCommerce\Connection\ChargeRequest $request): CheckoutReceivableRequest
    {
        $payer = $request->payer;
        return new CheckoutReceivableRequest(description: $request->description, currency: Currency::from($request->amount->currency()), amount: $request->amount->toText(), dueDate: $request->dueDate, codeExpiresAt: $request->codeExpiresAt, merchantReference: $request->merchantReference, payer: new Payer($payer->name, $payer->document, $payer->documentType !== null ? DocumentType::from($payer->documentType) : null, $payer->email, $payer->phoneNumber));
    }
}
