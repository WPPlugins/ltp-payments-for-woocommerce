<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/** Un aviso ya verificado y decodificado. */
interface WebhookEvent
{
    /** El tipo, tal como llegó en `X-LatinPay-Event` (`payment.succeeded`…). */
    public function type(): string;
    /** `X-LatinPay-Event-Id`: estable entre reintentos y reenvíos. */
    public function eventId(): string;
    /**
     * El cuerpo completo decodificado.
     *
     * @return array<string, mixed>
     */
    public function payload(): array;
}
