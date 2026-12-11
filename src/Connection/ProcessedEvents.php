<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Recuerda qué eventos ya se procesaron, por `X-LatinPay-Event-Id` (estable entre reintentos). Puerto del PLUGIN;
 * {@see SdkEventStore} lo adapta al `EventStore` del SDK. La implementación vive en `Webhooks` (tabla `ltp_payments_events`).
 *
 * El verificador solo CONSULTA (`has`). Quien procesa llama a `markProcessed` DESPUÉS de aplicar el evento con éxito: si el
 * procesamiento falla, LatinPay sigue reintentando.
 */
interface ProcessedEvents
{
    public function has(string $eventId): bool;
    public function markProcessed(string $eventId): void;
}
