<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Responses;

use LTPPaymentsVendor\LatinPay\Errors\AlreadyPaidError;
use LTPPaymentsVendor\LatinPay\Errors\ApiError;
use LTPPaymentsVendor\LatinPay\Errors\AuthenticationError;
use LTPPaymentsVendor\LatinPay\Errors\CodeExpiredError;
use LTPPaymentsVendor\LatinPay\Errors\InternalError;
use LTPPaymentsVendor\LatinPay\Errors\MissingFieldsError;
use LTPPaymentsVendor\LatinPay\Errors\NotFoundError;
use LTPPaymentsVendor\LatinPay\Errors\OperationInProgressError;
use LTPPaymentsVendor\LatinPay\Errors\PermissionError;
use LTPPaymentsVendor\LatinPay\Errors\RateLimitedError;
use LTPPaymentsVendor\LatinPay\Errors\UncertainResultError;
use LTPPaymentsVendor\LatinPay\Errors\UnexpectedResponseError;
use LTPPaymentsVendor\LatinPay\Errors\UnknownCodeError;
use LTPPaymentsVendor\LatinPay\Errors\ValidationError;
use LTPPaymentsVendor\LatinPay\Http\HttpResponse;
use LTPPaymentsVendor\LatinPay\Http\TransportFailure;
use LTPPaymentsVendor\LatinPay\Http\TransportFailureReason;
/**
 * Clasifica lo que respondió la API (spec/behavior/02-respuestas-y-errores.md). Hito M2.
 *
 * Tres resultados: ÉXITO (devuelve el {@see ApiEnvelope}), ERROR (lanza un subtipo de ApiError, o
 * UnexpectedResponseError) o INCIERTO (lanza UncertainResultError). Se decide SOLO por `codigo_respuesta`.
 *
 * La tabla código → error está en {@see \LatinPay\Errors\ApiError::classFor()}.
 *
 * Vectores: spec/vectors/response-envelope.json.
 */
final class ResponseClassifier
{
    /**
     * @throws \LatinPay\Errors\LatinPayError
     */
    public function classify(
        #[\SensitiveParameter]
        HttpResponse $response
    ): ApiEnvelope
    {
        if ($response->status >= 500 && $response->status <= 599) {
            throw new UncertainResultError('Core respondió con un error de infraestructura; no se puede confirmar la operación.', UncertainResultError::REASON_HTTP_5XX);
        }
        if ($response->status !== 200) {
            throw $this->unexpected($response);
        }
        try {
            $body = json_decode($response->body, \true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new UncertainResultError('No se puede interpretar la respuesta de Core ni confirmar la operación.', UncertainResultError::REASON_UNREADABLE_BODY, $error);
        }
        if (!is_array($body) || !is_string($body['codigo_respuesta'] ?? null) || $body['codigo_respuesta'] === '' || !is_string($body['descripcion_respuesta'] ?? null) || !array_key_exists('data', $body)) {
            throw $this->unexpected($response);
        }
        $code = $body['codigo_respuesta'];
        $description = $body['descripcion_respuesta'];
        $data = $body['data'];
        $headers = array_change_key_case($response->headers, \CASE_LOWER);
        if ($code !== '00') {
            throw $this->businessError($code, $description, $data, $response, $headers);
        }
        if ($data !== null) {
            if (!is_array($data)) {
                throw $this->unexpected($response);
            }
            $fields = [];
            foreach ($data as $key => $value) {
                if (!is_string($key)) {
                    throw $this->unexpected($response);
                }
                $fields[$key] = $value;
            }
            $data = $fields;
        }
        return new ApiEnvelope(code: $code, description: $description, data: $data, httpStatus: $response->status, rateLimit: $this->rateLimit($headers), replayed: strtolower(trim($headers['idempotent-replayed'] ?? '')) === 'true', rawBody: $response->body, requestId: $headers['x-request-id'] ?? null);
    }
    /**
     * Un fallo de transporte siempre es un resultado incierto.
     *
     * @throws \LatinPay\Errors\UncertainResultError
     */
    public function classifyFailure(TransportFailure $failure): never
    {
        $reason = match ($failure->reason) {
            TransportFailureReason::Timeout => UncertainResultError::REASON_TIMEOUT,
            TransportFailureReason::ConnectionError => UncertainResultError::REASON_CONNECTION_ERROR,
        };
        throw new UncertainResultError('El transporte no pudo confirmar si la operación se procesó.', $reason, $failure);
    }
    /** @param array<string, string> $headers */
    private function businessError(
        string $code,
        string $description,
        #[\SensitiveParameter]
        mixed $details,
        #[\SensitiveParameter]
        HttpResponse $response,
        array $headers
    ): ApiError
    {
        $raw = $response->body;
        // Los constructores de RateLimitedError y UnknownCodeError tienen argumentos propios.
        return match (ApiError::classFor($code)) {
            ValidationError::class => new ValidationError($description, $details, $raw),
            MissingFieldsError::class => new MissingFieldsError($description, $details, $raw),
            NotFoundError::class => new NotFoundError($description, $details, $raw),
            AlreadyPaidError::class => new AlreadyPaidError($description, $details, $raw),
            OperationInProgressError::class => new OperationInProgressError($description, $details, $raw),
            CodeExpiredError::class => new CodeExpiredError($description, $details, $raw),
            AuthenticationError::class => new AuthenticationError($description, $details, $raw),
            PermissionError::class => new PermissionError($description, $details, $raw),
            RateLimitedError::class => new RateLimitedError($description, $this->seconds($headers['retry-after'] ?? null), $details, $raw),
            InternalError::class => new InternalError($description, $details, $raw),
            default => new UnknownCodeError($code, $description, $details, $raw),
        };
    }
    /** @param array<string, string> $headers */
    private function rateLimit(array $headers): ?RateLimitInfo
    {
        $limit = $this->seconds($headers['x-ratelimit-limit'] ?? null);
        $remaining = $this->seconds($headers['x-ratelimit-remaining'] ?? null);
        $reset = $this->seconds($headers['x-ratelimit-reset'] ?? null);
        $retryAfter = $this->seconds($headers['retry-after'] ?? null);
        if ($limit === null && $remaining === null && $reset === null && $retryAfter === null) {
            return null;
        }
        return new RateLimitInfo($limit, $remaining, $reset, $retryAfter);
    }
    private function seconds(?string $value): ?int
    {
        if ($value === null || preg_match('/\A[0-9]+\z/', $value) !== 1) {
            return null;
        }
        $digits = ltrim($value, '0');
        $maximum = (string) \PHP_INT_MAX;
        if (strlen($digits) > strlen($maximum) || strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0) {
            return null;
        }
        return $digits === '' ? 0 : (int) $digits;
    }
    private function unexpected(
        #[\SensitiveParameter]
        HttpResponse $response
    ): UnexpectedResponseError
    {
        return new UnexpectedResponseError('La respuesta de Core no corresponde al formato esperado.', $response->status, $response->body, $response->header('x-request-id'));
    }
}
