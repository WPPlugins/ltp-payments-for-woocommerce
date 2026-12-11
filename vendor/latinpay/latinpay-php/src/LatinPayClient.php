<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay;

use LTPPaymentsVendor\LatinPay\Errors\InvalidRequestError;
use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Receivables\CreateReceivableRequest;
use LTPPaymentsVendor\LatinPay\Receivables\IdempotencyKey;
use LTPPaymentsVendor\LatinPay\Receivables\PayerDocumentPolicy;
use LTPPaymentsVendor\LatinPay\Receivables\Receivable;
use LTPPaymentsVendor\LatinPay\Receivables\ReceivableMapper;
use LTPPaymentsVendor\LatinPay\Support\RuntimeSupport;
/**
 * El cliente de la API de Core: crear y consultar cobros (spec/behavior/03-cobros.md). Hito M2.
 *
 * NO hay `deleteReceivable` ni editar: el SDK no elimina ni modifica cobros (decisión del proyecto, spec/behavior/03).
 * Tampoco REINTENTA: cada llamada hace un solo intento y, si falla, lanza el error (spec/behavior/04). Si el resultado es
 * incierto, quien integra repite `createReceivable` con la misma `Idempotency-Key`, que el error le devuelve.
 *
 * Es la fachada: solo arma las piezas de cada funcionalidad. La lógica vive en ellas (Authentication, Http, Responses,
 * Receivables). Cómo se arma cada petición está en spec/behavior/06 («Cómo se arma la petición») y lo comprueba
 * `spec/vectors/requests.json`.
 *
 * Todas las operaciones lanzan subtipos de {@see \LatinPay\Errors\LatinPayError}: atrapa esa clase para atrapar cualquiera.
 */
final class LatinPayClient
{
    private const RECEIVABLES_PATH = '/api/v1/receivables';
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
     * Crea un cobro con UN solo intento. Envía siempre `Idempotency-Key`: si no la das, se genera una (UUID v4).
     *
     * Si la llamada falla, el error devuelve la clave (`$error->idempotencyKey()`): ante un `UncertainResultError` el cobro
     * pudo crearse y no tienes su `id`, así que la vía de recuperación es repetir `createReceivable` con ESA clave (Core
     * devuelve el cobro ya creado en vez de crear otro). La clave generada solo protege el reintento de esta llamada; entre
     * llamadas distintas, o tras reiniciar el proceso, dala tú (por ejemplo, derivada del número de pedido).
     *
     * La clave NO se valida aquí (más allá de que no inyecte una cabecera): si no cumple el formato, Core responde `10`.
     *
     * @throws \LatinPay\Errors\InvalidRequestError Si un texto no es UTF-8 válido, o la clave lleva un salto de línea.
     * @throws \LatinPay\Errors\LatinPayError
     */
    public function createReceivable(CreateReceivableRequest $request, ?string $idempotencyKey = null): Receivable
    {
        $key = $idempotencyKey ?? IdempotencyKey::generate();
        if (preg_match('/[\x00-\x1F\x7F]/', $key) === 1) {
            // El problema ES la clave: no se pudo enviar, así que este error no la lleva.
            throw new InvalidRequestError('La Idempotency-Key no puede llevar saltos de línea ni caracteres de control.');
        }
        try {
            PayerDocumentPolicy::default()->enforce($request->payer->documentType, $request->payer->document, $request->currency, $request->amount, $request->commissionAmount);
            return $this->execute('POST', self::RECEIVABLES_PATH, $this->encode($request), ['Idempotency-Key' => $key]);
        } catch (LatinPayError $error) {
            throw $error->attachIdempotencyKey($key);
        }
    }
    /**
     * Consulta un cobro. El `id` es UN segmento de ruta: se codifica en porcentaje, así que un `/` o un `?` en él no
     * cambian la petición. No envía `Idempotency-Key` y sus errores no llevan clave.
     *
     * Solo se consulta por el `id` (UUID) que devolvió `createReceivable`: el código de búsqueda (`lookupCode`) no sirve y
     * Core responde `NotFoundError`. Guarda el `id` de cada cobro que creas.
     *
     * @throws \LatinPay\Errors\InvalidRequestError Si el `id` está vacío (la ruta apuntaría al listado de cobros).
     * @throws \LatinPay\Errors\LatinPayError
     */
    public function getReceivable(string $id): Receivable
    {
        if ($id === '') {
            throw new InvalidRequestError('El id del cobro no puede estar vacío.');
        }
        $path = self::RECEIVABLES_PATH . '/' . rawurlencode($id);
        return $this->execute('GET', $path, '', []);
    }
    /**
     * @throws \LatinPay\Errors\InvalidRequestError Si un texto no es UTF-8 válido.
     */
    private function encode(CreateReceivableRequest $request): string
    {
        try {
            return json_encode($request->toArray(), self::JSON_FLAGS);
        } catch (\JsonException $error) {
            throw new InvalidRequestError('La petición lleva un texto que no es UTF-8 válido y no se puede codificar a JSON.', $error);
        }
    }
    /**
     * UNA petición (firma, envío y clasificación en {@see ApiCaller}) y el mapeo del cobro. No repite nada (spec/behavior/04).
     *
     * @param array<string, string> $extra Cabeceras propias de la operación (`Idempotency-Key`).
     */
    private function execute(string $method, string $path, string $body, array $extra): Receivable
    {
        return $this->mapper->receivable($this->caller->send($method, $path, $body, $extra));
    }
}
