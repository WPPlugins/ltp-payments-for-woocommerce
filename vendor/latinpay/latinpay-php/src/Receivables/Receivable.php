<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

use LTPPaymentsVendor\LatinPay\Responses\RateLimitInfo;
/**
 * Un cobro, tal como lo devuelven crear y consultar. Los campos que solo trae la consulta son `null` al crear.
 * `pendingDeletionAt` es la excepción: también viene en el alta (`null` en un alta nueva y en el replay de un cobro vigente; solo
 * trae fecha en un replay con baja programada).
 * Los importes son texto.
 */
final readonly class Receivable
{
    /**
     * @param array<string, mixed> $raw El `data` completo de la respuesta, para campos que el SDK aún no tipa.
     */
    public function __construct(
        public string $id,
        public ReceivableStatus $status,
        public string $subtotalAmount,
        public string $commissionAmount,
        public string $amount,
        public string $currency,
        public ?string $merchantReference,
        public string $dueDate,
        public PaymentCodeType $paymentCodeType,
        public ?PaymentOrder $paymentOrder,
        public bool $replayed = \false,
        public ?string $remainingAmount = null,
        public ?string $lateFeeToday = null,
        public ?string $totalDueToday = null,
        public ?string $pendingDeletionAt = null,
        public ?BankPublication $bankPublication = null,
        public array $raw = [],
        /** Los `x-ratelimit-*` de la respuesta (Core los manda en toda respuesta autenticada). */
        public ?RateLimitInfo $rateLimit = null
    )
    {
    }
    /**
     * Los campos como mapa en `snake_case`, con los nombres de la API (los usa el ejecutor de vectores).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = $this->raw;
        $order = $this->paymentOrder;
        if ($order === null) {
            $data['payment_order'] = null;
        } else {
            $rawOrder = $data['payment_order'] ?? null;
            $orderData = is_array($rawOrder) ? $rawOrder : [];
            $rawCodes = $orderData['payment_codes'] ?? null;
            $codes = is_array($rawCodes) ? $rawCodes : [];
            $data['payment_order'] = array_replace($orderData, ['id' => $order->id, 'status' => $order->status, 'expires_at' => $order->expiresAt, 'payment_url' => $order->paymentUrl, 'payment_codes' => array_replace($codes, ['lookup_code' => $order->lookupCode, 'numeric_cdp' => $order->numericCdp, 'qr_payload' => $order->qrPayload])]);
        }
        return array_replace($data, [
            'id' => $this->id,
            // Un valor fuera del catálogo se devuelve tal como llegó de la API (`raw`), no el marcador `Unknown`.
            'status' => $this->status === ReceivableStatus::Unknown ? $this->rawText('status', $this->status->value) : $this->status->value,
            'subtotal_amount' => $this->subtotalAmount,
            'commission_amount' => $this->commissionAmount,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'merchant_reference' => $this->merchantReference,
            'due_date' => $this->dueDate,
            'payment_code_type' => $this->paymentCodeType === PaymentCodeType::Unknown ? $this->rawText('payment_code_type', $this->paymentCodeType->value) : $this->paymentCodeType->value,
            'replayed' => $this->replayed,
            'remaining_amount' => $this->remainingAmount,
            'late_fee_today' => $this->lateFeeToday,
            'total_due_today' => $this->totalDueToday,
            'pending_deletion_at' => $this->pendingDeletionAt,
            'bank_publication' => $this->bankPublication === BankPublication::Unknown ? $this->rawText('bank_publication', $this->bankPublication->value) : $this->bankPublication?->value,
            'lookup_code' => $order?->lookupCode,
            'numeric_cdp' => $order?->numericCdp,
            'payment_url' => $order?->paymentUrl,
            'expires_at' => $order?->expiresAt,
            'raw' => $this->raw,
        ]);
    }
    /** El texto que la API mandó en `$key` (para los valores fuera del catálogo), o `$fallback` si no está. */
    private function rawText(string $key, string $fallback): string
    {
        $value = $this->raw[$key] ?? null;
        return is_string($value) ? $value : $fallback;
    }
}
