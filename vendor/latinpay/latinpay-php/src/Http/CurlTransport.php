<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Http;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Support\UrlPolicy;
/**
 * El transporte por defecto, con ext-curl. Hito M2.
 *
 * Debe: no seguir redirecciones (`CURLOPT_FOLLOWLOCATION` en falso), enviar el cuerpo como bytes (`CURLOPT_POSTFIELDS`
 * con el string, sin arreglos), poner los dos tiempos (conexión y total) desde `timeoutSeconds`, devolver las cabeceras
 * en minúscula y traducir `CURLE_OPERATION_TIMEDOUT` y los errores de conexión a {@see TransportFailure}.
 * Limita la respuesta a 1 MiB de cuerpo y 64 KiB de cabeceras; una respuesta abortada es un fallo de transporte.
 * Una configuración local inválida (incluida la ausencia de ext-curl) lanza {@see InvalidConfigError} antes de enviar.
 *
 * Solo habla `https` (`CURLOPT_PROTOCOLS` y `CURLOPT_REDIR_PROTOCOLS`); `http` se habilita únicamente para una URL `http`
 * permitida: hacia `127.0.0.1`, `::1` o `localhost`, o con `$allowInsecureHttp` (solo desarrollo). Una URL con usuario o
 * contraseña se rechaza.
 *
 * Un plugin de WordPress aporta su propio adaptador sobre `wp_remote_request` en lugar de este.
 */
final class CurlTransport implements Transport
{
    private const MAX_RESPONSE_BYTES = 1048576;
    private const MAX_HEADER_BYTES = 65536;
    /** @param bool $allowInsecureHttp `http` hacia un host que no es loopback. Solo desarrollo; nunca en producción. */
    public function __construct(private readonly bool $allowInsecureHttp = \false)
    {
    }
    /**
     * @throws InvalidConfigError
     * @throws TransportFailure
     */
    public function send(HttpRequest $request): HttpResponse
    {
        $timeoutMs = $this->timeoutMilliseconds($request->timeoutSeconds);
        $headers = $this->requestHeaders($request->headers);
        if (preg_match('/[\x00-\x20\x7f]/', $request->url) === 1 || preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $request->method) !== 1) {
            throw new InvalidConfigError('La petición debe tener una URL HTTP(S) y un método HTTP válidos.');
        }
        if (!UrlPolicy::isAllowed($request->url, $this->allowInsecureHttp)) {
            throw new InvalidConfigError('La petición debe tener una URL HTTP(S) permitida: https, sin usuario ni contraseña (http solo hacia' . ' 127.0.0.1, ::1 o localhost, o con allowInsecureHttp en desarrollo).');
        }
        if (!function_exists('curl_init')) {
            throw new InvalidConfigError('CurlTransport requiere ext-curl; habilítala o proporciona otro Transport.');
        }
        $protocols = self::protocolsFor($request->url);
        $handle = curl_init($request->url);
        if ($handle === \false) {
            throw new TransportFailure(TransportFailureReason::ConnectionError);
        }
        $body = '';
        $responseHeaders = [];
        $headerBytes = 0;
        $tooLarge = \false;
        try {
            $options = [\CURLOPT_HTTPHEADER => $headers, \CURLOPT_FOLLOWLOCATION => \false, \CURLOPT_MAXREDIRS => 0, \CURLOPT_PROTOCOLS => $protocols, \CURLOPT_REDIR_PROTOCOLS => $protocols, \CURLOPT_PATH_AS_IS => \true, \CURLOPT_SSL_VERIFYPEER => \true, \CURLOPT_SSL_VERIFYHOST => 2, \CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs, \CURLOPT_TIMEOUT_MS => $timeoutMs, \CURLOPT_NOSIGNAL => \true, \CURLOPT_FAILONERROR => \false, \CURLOPT_RETURNTRANSFER => \false, \CURLOPT_HEADER => \false, \CURLOPT_HEADERFUNCTION => static function (\CurlHandle $curl, string $line) use (&$responseHeaders, &$headerBytes, &$tooLarge): int {
                $length = strlen($line);
                $headerBytes += $length;
                if ($headerBytes > self::MAX_HEADER_BYTES) {
                    $tooLarge = \true;
                    return 0;
                }
                // Un proxy o una respuesta provisional (100/103) pueden preceder al bloque definitivo.
                if (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $name = strtolower(trim($name));
                    $value = trim($value);
                    $responseHeaders[$name] = isset($responseHeaders[$name]) ? $responseHeaders[$name] . ', ' . $value : $value;
                }
                return $length;
            }, \CURLOPT_WRITEFUNCTION => static function (\CurlHandle $curl, string $chunk) use (&$body, &$tooLarge): int {
                $length = strlen($chunk);
                if ($length > self::MAX_RESPONSE_BYTES - strlen($body)) {
                    $tooLarge = \true;
                    return 0;
                }
                $body .= $chunk;
                return $length;
            }];
            if ($request->body !== '') {
                // Pasar texto, nunca un arreglo: cURL no debe convertir el JSON en multipart/form-data.
                $options[\CURLOPT_POSTFIELDS] = $request->body;
            }
            $options[\CURLOPT_CUSTOMREQUEST] = $request->method;
            if (!curl_setopt_array($handle, $options)) {
                throw new InvalidConfigError('No se pudieron configurar las opciones del transporte HTTP.');
            }
            if (curl_exec($handle) === \false) {
                if ($tooLarge) {
                    // El servidor pudo procesar la petición: no hay una respuesta completa que permita confirmarlo.
                    throw new TransportFailure(TransportFailureReason::ConnectionError, 'La respuesta superó el límite de tamaño permitido.');
                }
                if (curl_errno($handle) === \CURLE_OPERATION_TIMEDOUT) {
                    throw new TransportFailure(TransportFailureReason::Timeout, 'Se agotó el tiempo máximo del intento HTTP.');
                }
                throw new TransportFailure(TransportFailureReason::ConnectionError, 'No se pudo completar el intercambio HTTP.');
            }
            return new HttpResponse((int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE), $responseHeaders, $body);
        } finally {
            // CurlHandle se libera al perder la última referencia (PHP >= 8.0).
            unset($handle);
        }
    }
    /**
     * Los protocolos que cURL puede usar para una URL YA validada: `https` siempre, más `http` solo si esa URL es `http` (un
     * `http` permitido por {@see UrlPolicy}). Requiere ext-curl.
     *
     * @internal Público solo para las pruebas.
     */
    public static function protocolsFor(string $url): int
    {
        return UrlPolicy::scheme($url) === 'http' ? \CURLPROTO_HTTPS | \CURLPROTO_HTTP : \CURLPROTO_HTTPS;
    }
    private function timeoutMilliseconds(float $seconds): int
    {
        $milliseconds = ceil($seconds * 1000);
        if (!is_finite($milliseconds) || $seconds <= 0.0 || $milliseconds > 2147483647) {
            throw new InvalidConfigError('El timeout debe ser positivo, finito y representable en milisegundos.');
        }
        // Incluso un timeout menor que 1 ms debe tener límite: cero significa esperar sin límite en cURL.
        return (int) $milliseconds;
    }
    /**
     * @param array<string, string> $headers
     * @return list<string>
     */
    private function requestHeaders(array $headers): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_string($value) || preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $name) !== 1 || strpbrk($value, "\r\n\x00") !== \false) {
                throw new InvalidConfigError('Las cabeceras HTTP deben tener nombres y valores válidos.');
            }
            $lines[] = $name . ': ' . $value;
        }
        return $lines;
    }
}
