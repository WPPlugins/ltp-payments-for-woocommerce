<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Http;

/**
 * El transporte HTTP. Recibe una petición ya firmada y devuelve la respuesta tal cual (estado, cabeceras y cuerpo).
 *
 * Es lo que se sustituye en las pruebas (un guion de respuestas) y lo que permite enchufar la biblioteca HTTP que ya use
 * el integrador (por ejemplo, el cliente HTTP de WordPress). Las implementaciones DEBEN:
 *  - enviar el cuerpo byte a byte, sin reescribirlo;
 *  - NO seguir redirecciones;
 *  - respetar `HttpRequest::$timeoutSeconds` en cada intento;
 *  - lanzar {@see TransportFailure} ante un tiempo agotado o un corte de conexión, sin filtrar errores nativos de red.
 * Una configuración local inválida puede lanzar {@see \LatinPay\Errors\InvalidConfigError} antes de enviar nada.
 */
interface Transport
{
    /**
     * @throws TransportFailure
     * @throws \LatinPay\Errors\InvalidConfigError
     */
    public function send(HttpRequest $request): HttpResponse;
}
