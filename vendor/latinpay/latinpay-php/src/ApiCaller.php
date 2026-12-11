<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay;

use LTPPaymentsVendor\LatinPay\Authentication\RequestSigner;
use LTPPaymentsVendor\LatinPay\Authentication\SignatureInput;
use LTPPaymentsVendor\LatinPay\Http\CurlTransport;
use LTPPaymentsVendor\LatinPay\Http\HttpRequest;
use LTPPaymentsVendor\LatinPay\Http\Transport;
use LTPPaymentsVendor\LatinPay\Http\TransportFailure;
use LTPPaymentsVendor\LatinPay\Responses\ApiEnvelope;
use LTPPaymentsVendor\LatinPay\Responses\ResponseClassifier;
/**
 * UNA petición firmada a Core: firma (hora y nonce nuevos), envía y clasifica la respuesta. No repite nada
 * (spec/behavior/04). La comparten {@see LatinPayClient} y {@see CheckoutClient}; cómo se arma la petición está en
 * spec/behavior/06 («Cómo se arma la petición») y lo comprueba `spec/vectors/requests.json`.
 *
 * @internal No es parte de la API pública: usa los clientes.
 */
final class ApiCaller
{
    private readonly RequestSigner $signer;
    private readonly Transport $transport;
    private readonly ResponseClassifier $classifier;
    public function __construct(private readonly ClientConfig $config)
    {
        $this->signer = new RequestSigner($config->signingKey);
        $this->transport = $config->transport ?? new CurlTransport($config->allowInsecureHttp);
        $this->classifier = new ResponseClassifier();
    }
    /**
     * @param array<string, string> $extra Cabeceras propias de la operación (`Idempotency-Key`).
     * @throws \LatinPay\Errors\LatinPayError
     */
    public function send(string $method, string $path, string $body, array $extra): ApiEnvelope
    {
        $url = $this->config->baseUrl . $path;
        // La ruta firmada es la de la URL FINAL (con el prefijo de la `baseUrl`, si lo hay) MÁS su query, tal como viaja
        // (spec/behavior/01, regla 3).
        $signedPath = parse_url($url, \PHP_URL_PATH);
        $signedPath = is_string($signedPath) && $signedPath !== '' ? $signedPath : $path;
        $query = parse_url($url, \PHP_URL_QUERY);
        if (is_string($query)) {
            $signedPath .= '?' . $query;
        }
        $headers = ['Accept' => 'application/json', 'User-Agent' => Version::userAgent($this->config->userAgentSuffix)];
        if ($body !== '') {
            $headers['Content-Type'] = 'application/json';
        }
        $headers = [...$headers, ...$extra];
        $signature = $this->signer->headers(new SignatureInput(clientId: $this->config->clientId, timestamp: $this->config->clock->now(), nonce: $this->config->nonceGenerator->generate(), method: $method, path: $signedPath, body: $body));
        // `extraHeaders` va DESPUÉS de firmar y no entra en la firma (solo para pruebas).
        $request = new HttpRequest($method, $url, [...$signature, ...$headers, ...$this->config->extraHeaders], $body, $this->config->timeoutSeconds);
        try {
            $response = $this->transport->send($request);
        } catch (TransportFailure $failure) {
            $this->classifier->classifyFailure($failure);
        }
        return $this->classifier->classify($response);
    }
}
