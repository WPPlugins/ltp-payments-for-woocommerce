<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * El cuerpo CERRADO de `POST /api/checkout/v1/receivables` («Solo cobros», spec/behavior/08-conexion.md, §5): un cobro tipo
 * `01` por pedido de una tienda conectada. Core rechaza con `10` cualquier otro campo, así que aquí no hay tipo de código,
 * mora, comisión ni mínimo.
 *
 * Los IMPORTES son texto (`"350.00"`), nunca `float`. `codeExpiresAt` es ISO 8601 con zona (por ejemplo,
 * `2026-11-18T10:00:00-05:00`) y a no más de 72 horas; `merchantReference` (hasta 20 caracteres) es el número de pedido.
 * El cliente exige el documento del pagador antes de enviar; el resto de reglas las responde Core con `10` u `11`.
 */
final readonly class CheckoutReceivableRequest
{
    public function __construct(public string $description, public Currency $currency, public string $amount, public string $dueDate, public string $codeExpiresAt, public string $merchantReference, public Payer $payer)
    {
    }
    /**
     * El cuerpo como mapa, solo con los campos permitidos; omite lo opcional del pagador que no se informó (no se envía
     * `null`). La serialización a JSON la hace el cliente, UNA sola vez.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['description' => $this->description, 'currency' => $this->currency->value, 'amount' => $this->amount, 'due_date' => $this->dueDate, 'code_expires_at' => $this->codeExpiresAt, 'merchant_reference' => $this->merchantReference, 'payer' => array_filter(['name' => $this->payer->name, 'email' => $this->payer->email, 'phone_number' => $this->payer->phoneNumber, 'document_type' => $this->payer->documentType?->value, 'document' => $this->payer->document], static fn(mixed $value): bool => $value !== null)];
    }
}
