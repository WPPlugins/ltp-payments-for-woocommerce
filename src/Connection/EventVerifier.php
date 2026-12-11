<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Verifica un aviso de LatinPay con las llaves y los almacenes de la tienda. La implementación (fase siguiente) envuelve al `WebhookVerifier` del SDK. */
interface EventVerifier
{
    /**
     * @param array<string, string|list<string>> $headers Las cabeceras de la petición.
     * @param string $rawBody El cuerpo en bruto, tal cual llegó.
     */
    public function verify(array $headers, string $rawBody): \LTPPayments\WooCommerce\Connection\WebhookVerdict;
    /**
     * Reconstruye un evento auténtico previamente verificado y almacenado en la cola de huérfanos.
     */
    public function parseStored(string $eventType, string $eventId, string $rawBody): ?\LTPPayments\WooCommerce\Connection\IncomingEvent;
}
