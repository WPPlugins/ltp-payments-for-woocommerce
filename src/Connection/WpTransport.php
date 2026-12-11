<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Http\HttpRequest;
use LTPPaymentsVendor\LatinPay\Http\HttpResponse;
use LTPPaymentsVendor\LatinPay\Http\Transport;
use LTPPaymentsVendor\LatinPay\Http\TransportFailure;
use LTPPaymentsVendor\LatinPay\Http\TransportFailureReason;
/**
 * El `Transport` del SDK sobre `wp_remote_request` (sin cURL directo): así el plugin usa la capa HTTP que el sitio ya
 * configuró (proxy, certificados, filtros). El SDK le entrega la petición YA FIRMADA; aquí solo se envía y se traduce.
 *
 * Cumple el contrato del SDK: envía el cuerpo tal cual, NO sigue redirecciones, respeta el tiempo límite de cada intento y
 * traduce un tiempo agotado o un corte de conexión a {@see TransportFailure} (sin filtrar mensajes nativos de red). Exige
 * `https` salvo que se haya permitido `http` (solo en modo desarrollo, {@see PortalEndpoints}).
 *
 * Para probarlo sin WordPress, la llamada real va detrás de una función inyectable: `$send(url, args)` devuelve la respuesta
 * de WordPress o un error, y `$isError` dice si lo es.
 */
final class WpTransport implements Transport
{
    /** El tamaño máximo que se lee de una respuesta (las de Core son pequeñas). */
    private const MAX_RESPONSE_BYTES = 1048576;
    /**
     * @param \Closure(string, array<string, mixed>): mixed $send Llama a `wp_remote_request`.
     * @param \Closure(mixed): bool $isError Dice si lo devuelto es un `WP_Error`.
     * @param \Closure(mixed): string $errorMessage El mensaje de un `WP_Error` (solo para clasificarlo; no se propaga).
     */
    public function __construct(private readonly bool $allowInsecureHttp, private readonly \Closure $send, private readonly \Closure $isError, private readonly \Closure $errorMessage)
    {
    }
    /** El transporte real de WordPress. */
    public static function wordPress(bool $allowInsecureHttp = \false): self
    {
        return new self($allowInsecureHttp, static fn(string $url, array $args): mixed => \wp_remote_request($url, $args), static fn(mixed $value): bool => \is_wp_error($value), static fn(mixed $error): string => $error instanceof \WP_Error ? $error->get_error_message() : '');
    }
    public function send(HttpRequest $request): HttpResponse
    {
        $scheme = strtolower((string) \wp_parse_url($request->url, \PHP_URL_SCHEME));
        if ($scheme !== 'https' && !($scheme === 'http' && $this->allowInsecureHttp)) {
            throw new InvalidConfigError('La URL de Core debe usar https.');
        }
        $args = ['method' => $request->method, 'headers' => $request->headers, 'body' => $request->body, 'timeout' => $request->timeoutSeconds, 'redirection' => 0, 'httpversion' => '1.1', 'sslverify' => \true, 'blocking' => \true, 'decompress' => \true, 'limit_response_size' => self::MAX_RESPONSE_BYTES];
        // VERIFICAR: que `wp_remote_request` con `redirection => 0` no siga redirecciones y que `limit_response_size` y
        // `timeout` (float) se respeten con el transporte cURL y con el de flujos de PHP de WordPress 6.6.
        $response = ($this->send)($request->url, $args);
        if (($this->isError)($response)) {
            throw new TransportFailure(self::classify(($this->errorMessage)($response)));
        }
        if (!is_array($response)) {
            throw new TransportFailure(TransportFailureReason::ConnectionError);
        }
        return new HttpResponse(self::status($response), self::headers($response['headers'] ?? []), self::body($response));
    }
    /** Un tiempo agotado se reconoce por el texto del error de WordPress/cURL; todo lo demás es un corte de conexión. */
    private static function classify(string $message): TransportFailureReason
    {
        return preg_match('/timed? ?out|timeout|error 28/i', $message) === 1 ? TransportFailureReason::Timeout : TransportFailureReason::ConnectionError;
    }
    /** @param array<mixed> $response */
    private static function status(array $response): int
    {
        $code = $response['response']['code'] ?? null;
        return is_int($code) ? $code : (is_string($code) && ctype_digit($code) ? (int) $code : 0);
    }
    /** @param array<mixed> $response */
    private static function body(array $response): string
    {
        $body = $response['body'] ?? '';
        return is_string($body) ? $body : '';
    }
    /**
     * Las cabeceras de WordPress llegan como `CaseInsensitiveDictionary` (con `getAll()`) o como arreglo; el SDK las quiere
     * en minúscula y como texto (varias con el mismo nombre se unen con coma).
     *
     * @return array<string, string>
     */
    private static function headers(mixed $headers): array
    {
        if (is_object($headers) && method_exists($headers, 'getAll')) {
            $headers = $headers->getAll();
        }
        $result = [];
        foreach (is_array($headers) ? $headers : [] as $name => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_string'));
            }
            if (is_string($value)) {
                $result[strtolower((string) $name)] = $value;
            }
        }
        return $result;
    }
}
