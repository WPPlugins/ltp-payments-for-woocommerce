<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay;

use LTPPaymentsVendor\LatinPay\Errors\InvalidRequestError;
use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Errors\UnexpectedResponseError;
use LTPPaymentsVendor\LatinPay\Receivables\CheckoutReceivableRequest;
use LTPPaymentsVendor\LatinPay\Receivables\PayerDocumentPolicy;
use LTPPaymentsVendor\LatinPay\Receivables\Receivable;
use LTPPaymentsVendor\LatinPay\Receivables\ReceivableMapper;
use LTPPaymentsVendor\LatinPay\Support\RuntimeSupport;
use LTPPaymentsVendor\LatinPay\Webhooks\WebhookKeySource;
use LTPPaymentsVendor\LatinPay\Webhooks\WebhookSigningKey;
/**
 * El cliente «Solo cobros» de una tienda conectada (spec/behavior/08-conexion.md, §5): crea un cobro tipo `01` por pedido en
 * `POST /api/checkout/v1/receivables`, firmado con la credencial de la tienda (`ConnectedStore::$clientId`, su llave y
 * `apiBaseUrl` como `baseUrl` del {@see ClientConfig}).
 *
 * Es la única escritura de esa credencial: cualquier ruta de `/api/v1/*` responde `41` (`PermissionError`), por eso no hay
 * consulta. La respuesta, su clasificación y sus errores son los de {@see LatinPayClient::createReceivable()}. Además lee las
 * llaves públicas de webhook del comercio ({@see webhookSigningKeys()}), que usa {@see \LatinPay\Webhooks\CheckoutKeyResolver}.
 *
 * UN solo intento (spec/behavior/04). La `Idempotency-Key` es OBLIGATORIA (por ejemplo, el ID interno del pedido): ante un
 * `UncertainResultError` repite con la misma clave y Core devuelve el cobro ya creado. Todo error de la llamada la devuelve
 * (`$error->idempotencyKey()`).
 */
final class CheckoutClient implements WebhookKeySource
{
    private const RECEIVABLES_PATH = '/api/checkout/v1/receivables';
    private const SIGNING_KEYS_PATH = '/api/checkout/v1/signing-keys';
    /** UTF-8 tal cual (no `\uXXXX`) y barras sin escapar; un texto inválido lanza en vez de producir un `null`. */
    private const JSON_FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;
    private readonly ApiCaller $caller;
    private readonly ReceivableMapper $mapper;
    public function __construct(ClientConfig $config)
    {
        RuntimeSupport::warnOnce($config->suppressRuntimeNotices);
        $this->caller = new ApiCaller($config);
        $this->mapper = new ReceivableMapper();
    }
    /**
     * Crea el cobro de un pedido con UN solo intento. Guarda el `id` del cobro junto al pedido: es por donde se le reconoce
     * en los webhooks.
     *
     * La clave no se valida más allá de que exista y no inyecte una cabecera: Core exige de 1 a 100 caracteres visibles y,
     * si no, responde `10` (`ValidationError`).
     *
     * @throws InvalidRequestError Si la clave está vacía o lleva un control, o un texto no es UTF-8 válido.
     * @throws LatinPayError
     */
    public function createReceivable(CheckoutReceivableRequest $request, string $idempotencyKey): Receivable
    {
        if ($idempotencyKey === '' || preg_match('/[\x00-\x1F\x7F]/', $idempotencyKey) === 1) {
            // El problema ES la clave: no se pudo enviar, así que este error no la lleva.
            throw new InvalidRequestError('La Idempotency-Key es obligatoria y no puede llevar saltos de línea ni caracteres de control.');
        }
        try {
            PayerDocumentPolicy::default()->enforce($request->payer->documentType, $request->payer->document, $request->currency, $request->amount);
            $body = $this->encode($request);
            return $this->mapper->receivable($this->caller->send('POST', self::RECEIVABLES_PATH, $body, ['Idempotency-Key' => $idempotencyKey]));
        } catch (LatinPayError $error) {
            throw $error->attachIdempotencyKey($idempotencyKey);
        }
    }
    /**
     * Las públicas con las que LatinPay firma HOY los webhooks del comercio (`GET /api/checkout/v1/signing-keys`, decisión P1):
     * la que firma y, en una rotación, la siguiente o la saliente. Una entrada ilegible se descarta.
     *
     * Pídela SOLO ante un `kid` desconocido (FL17): {@see \LatinPay\Webhooks\CheckoutKeyResolver} ya lo hace con límite de
     * frecuencia y caché negativa. Nunca por cron.
     *
     * @return list<WebhookSigningKey>
     * @throws LatinPayError
     */
    public function webhookSigningKeys(): array
    {
        $envelope = $this->caller->send('GET', self::SIGNING_KEYS_PATH, '', []);
        $keys = $envelope->data['keys'] ?? null;
        if (!is_array($keys) || !array_is_list($keys)) {
            throw new UnexpectedResponseError('Core respondió las llaves de webhook sin la lista «keys».', $envelope->httpStatus, $envelope->rawBody, $envelope->requestId);
        }
        return WebhookSigningKey::listFromArray($keys);
    }
    /**
     * @throws InvalidRequestError Si un texto no es UTF-8 válido.
     */
    private function encode(CheckoutReceivableRequest $request): string
    {
        try {
            return json_encode($request->toArray(), self::JSON_FLAGS);
        } catch (\JsonException $error) {
            throw new InvalidRequestError('La petición lleva un texto que no es UTF-8 válido y no se puede codificar a JSON.', $error);
        }
    }
}
