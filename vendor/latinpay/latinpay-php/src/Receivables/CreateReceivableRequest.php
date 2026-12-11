<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * El cuerpo de `POST /api/v1/receivables` (spec/behavior/03-cobros.md).
 *
 * Los IMPORTES son texto (`"350.00"`), nunca `float`. El cliente exige el documento del pagador antes de enviar; el
 * resto de reglas de negocio (monto mínimo, formato de dígitos, documento propio) las responde la API con `10` o `11`.
 */
final readonly class CreateReceivableRequest
{
    public function __construct(
        public string $description,
        public Currency $currency,
        public string $amount,
        public string $dueDate,
        public Payer $payer,
        public ?string $commissionAmount = null,
        public ?string $codeExpiresAt = null,
        public PaymentCodeType $paymentCodeType = PaymentCodeType::PaymentCode,
        public ?string $merchantReference = null,
        public ?string $issueDate = null,
        public ?string $installmentNumber = null,
        public ?string $bankOperationNumber = null,
        public ?string $productCode = null,
        public ?string $minimumAmount = null,
        public ?string $lookupCode = null,
        public ?string $lateFeeAmount = null,
        /** Solo tipo "02": búsqueda por código de cliente, DNI o RUC. */
        public ?SearchKeyType $searchKeyType = null,
        /** Solo tipo "02", con Carné de Extranjería y sin lookupCode; Core construye el código. */
        public ?LookupCodeStrategy $lookupCodeStrategy = null,
        /** Prefijo de 3 a 5 letras, obligatorio con lookupCodeStrategy. Las reglas las valida Core. */
        public ?string $lookupCodePrefix = null
    )
    {
    }
    /**
     * El cuerpo como mapa: omite lo que no se informó (no se envía `null`). La serialización a JSON la hace el cliente,
     * UNA sola vez, y esos mismos bytes se firman y se envían.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payer = array_filter(['name' => $this->payer->name, 'document' => $this->payer->document, 'document_type' => $this->payer->documentType?->value, 'email' => $this->payer->email, 'phone_number' => $this->payer->phoneNumber], static fn(mixed $value): bool => $value !== null);
        return array_filter(['description' => $this->description, 'currency' => $this->currency->value, 'amount' => $this->amount, 'due_date' => $this->dueDate, 'payer' => $payer, 'commission_amount' => $this->commissionAmount, 'code_expires_at' => $this->codeExpiresAt, 'payment_code_type' => $this->paymentCodeType->value, 'merchant_reference' => $this->merchantReference, 'issue_date' => $this->issueDate, 'installment_number' => $this->installmentNumber, 'bank_operation_number' => $this->bankOperationNumber, 'product_code' => $this->productCode, 'minimum_amount' => $this->minimumAmount, 'lookup_code' => $this->lookupCode, 'late_fee_amount' => $this->lateFeeAmount, 'search_key_type' => $this->searchKeyType?->value, 'lookup_code_strategy' => $this->lookupCodeStrategy?->value, 'lookup_code_prefix' => $this->lookupCodePrefix], static fn(mixed $value): bool => $value !== null);
    }
}
