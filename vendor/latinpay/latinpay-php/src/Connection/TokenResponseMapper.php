<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Connection;

use LTPPaymentsVendor\LatinPay\Authentication\Ed25519KeyPair;
use LTPPaymentsVendor\LatinPay\Authentication\SignatureInput;
use LTPPaymentsVendor\LatinPay\Errors\ConnectionError;
use LTPPaymentsVendor\LatinPay\Errors\ConnectionUnavailableError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidConnectRequestError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidGrantError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidProofError;
use LTPPaymentsVendor\LatinPay\Errors\MerchantNotEligibleError;
use LTPPaymentsVendor\LatinPay\Errors\SlowDownError;
use LTPPaymentsVendor\LatinPay\Errors\UncertainResultError;
use LTPPaymentsVendor\LatinPay\Errors\UnexpectedResponseError;
use LTPPaymentsVendor\LatinPay\Http\HttpResponse;
use LTPPaymentsVendor\LatinPay\Http\TransportFailure;
use LTPPaymentsVendor\LatinPay\Http\TransportFailureReason;
use LTPPaymentsVendor\LatinPay\Support\UrlPolicy;
use LTPPaymentsVendor\LatinPay\Webhooks\WebhookSigningKey;
/**
 * De la respuesta de `POST {portal_api}/api/v1/connect/token` a {@see ConnectedStore} o a un error tipado
 * (spec/behavior/08-conexion.md, §4). Se decide por el `error` del cuerpo; un 503 es siempre `temporarily_unavailable`.
 *
 * Un fallo de transporte, un 5xx que no es 503 o un cuerpo ilegible no dicen si el código se consumió: son
 * {@see UncertainResultError}, y la tienda empieza de nuevo (no hay forma segura de repetir el canje).
 */
final class TokenResponseMapper
{
    private const ERRORS = [InvalidConnectRequestError::ERROR => InvalidConnectRequestError::class, InvalidGrantError::ERROR => InvalidGrantError::class, InvalidProofError::ERROR => InvalidProofError::class, MerchantNotEligibleError::ERROR => MerchantNotEligibleError::class, ConnectionUnavailableError::ERROR => ConnectionUnavailableError::class];
    /**
     * @param bool $allowInsecureHttp El de la `ConnectionConfig` que hizo el canje: el `api_base_url` sigue su misma política
     *                                (`https`; `http` solo hacia loopback o con esta opción).
     */
    public function __construct(private readonly bool $allowInsecureHttp = \false)
    {
    }
    /**
     * @throws \LatinPay\Errors\LatinPayError
     */
    public function connectedStore(
        #[\SensitiveParameter]
        HttpResponse $response,
        Ed25519KeyPair $keyPair,
        string $publicKeyRaw
    ): ConnectedStore
    {
        if ($response->status !== 200) {
            throw $this->error($response);
        }
        $body = $this->decode($response->body);
        if ($body === null) {
            throw new UnexpectedResponseError('El Portal respondió 200 al canje sin un objeto JSON: la tienda pudo quedar conectada sin que se' . ' sepa con qué credencial. Empieza la conexión de nuevo.', 200, $response->body, $response->header('x-request-id'));
        }
        $fields = [];
        foreach (['client_id', 'merchant_id', 'webhook_id', 'api_base_url', 'public_key_fingerprint'] as $name) {
            $value = $body[$name] ?? null;
            if (!is_string($value) || $value === '') {
                throw $this->unexpected("falta «{$name}» o no es texto", $response);
            }
            $fields[$name] = $value;
        }
        if (preg_match(SignatureInput::CLIENT_ID_PATTERN, $fields['client_id']) !== 1) {
            throw $this->unexpected('el client_id lleva espacios o caracteres de control', $response);
        }
        if (!UrlPolicy::isAllowed($fields['api_base_url'], $this->allowInsecureHttp)) {
            throw $this->unexpected('api_base_url no es una URL https sin usuario ni contraseña (http solo hacia loopback o con' . ' allowInsecureHttp)', $response);
        }
        $scopes = $body['scopes'] ?? [];
        if (!is_array($scopes) || !array_is_list($scopes) || array_filter($scopes, 'is_string') !== $scopes) {
            throw $this->unexpected('scopes no es una lista de textos', $response);
        }
        if (!hash_equals(PossessionProof::fingerprint($publicKeyRaw), $fields['public_key_fingerprint'])) {
            throw $this->unexpected('la huella registrada no es la de la llave que generó la tienda', $response);
        }
        return new ConnectedStore(
            $fields['client_id'],
            $fields['merchant_id'],
            $fields['webhook_id'],
            rtrim($fields['api_base_url'], '/'),
            $scopes,
            $fields['public_key_fingerprint'],
            $keyPair,
            // Opcional: sin ellas (o ilegibles) la tienda no deja de conectar; las pide a Core ante el primer `kid`.
            WebhookSigningKey::listFromArray($body['webhook_signing_keys'] ?? null)
        );
    }
    /**
     * @throws UncertainResultError
     */
    public function transportFailure(TransportFailure $failure): never
    {
        $reason = match ($failure->reason) {
            TransportFailureReason::Timeout => UncertainResultError::REASON_TIMEOUT,
            TransportFailureReason::ConnectionError => UncertainResultError::REASON_CONNECTION_ERROR,
        };
        throw new UncertainResultError('No se sabe si el Portal procesó el canje: el código pudo consumirse. Empieza la conexión de nuevo.', $reason, $failure);
    }
    private function error(
        #[\SensitiveParameter]
        HttpResponse $response
    ): ConnectionError|UncertainResultError|UnexpectedResponseError
    {
        $body = $this->decode($response->body);
        $code = is_string($body['error'] ?? null) ? $body['error'] : null;
        $description = is_string($body['error_description'] ?? null) ? $body['error_description'] : null;
        if ($response->status === 503) {
            return new ConnectionUnavailableError($response->status, $description);
        }
        if ($code === SlowDownError::ERROR) {
            return new SlowDownError($this->seconds($response->header('retry-after')), $response->status, $description);
        }
        if ($code !== null && isset(self::ERRORS[$code])) {
            $class = self::ERRORS[$code];
            return new $class($response->status, $description);
        }
        if ($response->status >= 500 && $response->status <= 599) {
            return new UncertainResultError('El Portal respondió con un error de infraestructura: no se sabe si el código se consumió.' . ' Empieza la conexión de nuevo.', UncertainResultError::REASON_HTTP_5XX);
        }
        return new UnexpectedResponseError(sprintf('El Portal respondió %d al canje sin un error conocido.', $response->status), $response->status, $response->body, $response->header('x-request-id'));
    }
    private function unexpected(
        string $why,
        #[\SensitiveParameter]
        HttpResponse $response
    ): UnexpectedResponseError
    {
        return new UnexpectedResponseError("La respuesta del canje no se entiende ({$why}). Empieza la conexión de nuevo.", $response->status, $response->body, $response->header('x-request-id'));
    }
    /** @return array<mixed>|null */
    private function decode(string $body): ?array
    {
        try {
            $decoded = json_decode($body, \true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($decoded) && !array_is_list($decoded) ? $decoded : null;
    }
    private function seconds(?string $value): ?int
    {
        return $value !== null && preg_match('/^\d{1,9}$/D', trim($value)) === 1 ? (int) trim($value) : null;
    }
}
