<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

use LTPPaymentsVendor\LatinPay\Errors\UnexpectedResponseError;
use LTPPaymentsVendor\LatinPay\Responses\ApiEnvelope;
/**
 * Convierte el `data` de un sobre de éxito en los resultados tipados. Hito M2.
 *
 * Importes como texto, tal cual llegan. `lookup_code`, `numeric_cdp`, `qr_payload` salen de
 * `data.payment_order.payment_codes`; `payment_url` y `expires_at`, de `data.payment_order`.
 */
final class ReceivableMapper
{
    public function receivable(
        #[\SensitiveParameter]
        ApiEnvelope $envelope
    ): Receivable
    {
        if ($envelope->code !== '00') {
            throw $this->invalid($envelope, 'codigo_respuesta');
        }
        $data = $this->object($envelope->data, $envelope, 'data');
        // Un valor FUERA DEL CATÁLOGO no falla (spec/behavior/03): llega como `Unknown` y el original queda en `raw`. Un campo
        // obligatorio ausente o de otro tipo sí es un error (`text()`).
        $status = ReceivableStatus::fromWire($this->text($data, 'status', $envelope));
        $codeType = PaymentCodeType::fromWire($this->text($data, 'payment_code_type', $envelope));
        $publication = $this->optionalText($data, 'bank_publication', $envelope);
        $bankPublication = $publication === null ? null : BankPublication::fromWire($publication);
        if (array_key_exists('payer', $data)) {
            $this->validatePayer($data['payer'], $envelope);
        }
        return new Receivable(id: $this->text($data, 'id', $envelope), status: $status, subtotalAmount: $this->text($data, 'subtotal_amount', $envelope), commissionAmount: $this->text($data, 'commission_amount', $envelope), amount: $this->text($data, 'amount', $envelope), currency: $this->text($data, 'currency', $envelope), merchantReference: $this->optionalText($data, 'merchant_reference', $envelope), dueDate: $this->text($data, 'due_date', $envelope), paymentCodeType: $codeType, paymentOrder: $this->paymentOrder($data['payment_order'] ?? null, $envelope), replayed: $envelope->replayed, remainingAmount: $this->optionalText($data, 'remaining_amount', $envelope), lateFeeToday: $this->optionalText($data, 'late_fee_today', $envelope), totalDueToday: $this->optionalText($data, 'total_due_today', $envelope), pendingDeletionAt: $this->optionalText($data, 'pending_deletion_at', $envelope), bankPublication: $bankPublication, raw: $data, rateLimit: $envelope->rateLimit);
    }
    private function paymentOrder(
        #[\SensitiveParameter]
        mixed $value,
        #[\SensitiveParameter]
        ApiEnvelope $envelope
    ): ?PaymentOrder
    {
        if ($value === null) {
            return null;
        }
        $path = 'data.payment_order';
        $data = $this->object($value, $envelope, $path);
        $codesPath = $path . '.payment_codes';
        $codes = $this->object($data['payment_codes'] ?? null, $envelope, $codesPath);
        return new PaymentOrder(id: $this->text($data, 'id', $envelope, $path), status: $this->text($data, 'status', $envelope, $path), expiresAt: $this->optionalText($data, 'expires_at', $envelope, $path), paymentUrl: $this->optionalText($data, 'payment_url', $envelope, $path), lookupCode: $this->text($codes, 'lookup_code', $envelope, $codesPath), numericCdp: $this->optionalText($codes, 'numeric_cdp', $envelope, $codesPath), qrPayload: $this->optionalText($codes, 'qr_payload', $envelope, $codesPath));
    }
    private function validatePayer(
        #[\SensitiveParameter]
        mixed $value,
        #[\SensitiveParameter]
        ApiEnvelope $envelope
    ): void
    {
        // El constructor público actual no tiene un DTO de pagador de salida: se conserva íntegro en raw/toArray.
        $path = 'data.payer';
        $data = $this->object($value, $envelope, $path);
        $this->text($data, 'name', $envelope, $path);
        foreach (['id', 'document', 'email', 'phone_number'] as $field) {
            $this->optionalText($data, $field, $envelope, $path);
        }
    }
    /** @return array<string, mixed> */
    private function object(
        #[\SensitiveParameter]
        mixed $value,
        #[\SensitiveParameter]
        ApiEnvelope $envelope,
        string $path
    ): array
    {
        if (!is_array($value) || array_is_list($value)) {
            throw $this->invalid($envelope, $path);
        }
        $object = [];
        foreach ($value as $key => $item) {
            if (!is_string($key)) {
                throw $this->invalid($envelope, $path);
            }
            $object[$key] = $item;
        }
        return $object;
    }
    /** @param array<string, mixed> $data */
    private function text(
        #[\SensitiveParameter]
        array $data,
        string $key,
        #[\SensitiveParameter]
        ApiEnvelope $envelope,
        string $path = 'data'
    ): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw $this->invalid($envelope, $path . '.' . $key);
        }
        return $value;
    }
    /** @param array<string, mixed> $data */
    private function optionalText(
        #[\SensitiveParameter]
        array $data,
        string $key,
        #[\SensitiveParameter]
        ApiEnvelope $envelope,
        string $path = 'data'
    ): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw $this->invalid($envelope, $path . '.' . $key);
        }
        return $value;
    }
    private function invalid(
        #[\SensitiveParameter]
        ApiEnvelope $envelope,
        string $field
    ): UnexpectedResponseError
    {
        return new UnexpectedResponseError(sprintf('Respuesta inválida: falta «%s» o tiene un tipo o valor inesperado.', $field), $envelope->httpStatus, $envelope->rawBody, $envelope->requestId);
    }
}
