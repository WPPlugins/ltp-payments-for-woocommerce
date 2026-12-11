<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

/**
 * Recuerda qué eventos ya se procesaron, por `X-LatinPay-Event-Id` (que es ESTABLE entre reintentos y reenvíos). La
 * entrega es «al menos una vez»: el mismo evento puede llegar más de una vez.
 *
 * El verificador solo CONSULTA (`has`). Quien integra llama a `markProcessed` DESPUÉS de procesar el evento con éxito: así,
 * si su propio procesamiento falla, LatinPay sigue reintentando.
 */
interface EventStore
{
    public function has(string $eventId): bool;
    public function markProcessed(string $eventId): void;
}
