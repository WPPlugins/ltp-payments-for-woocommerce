<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * Quien paga. El nombre es siempre obligatorio. El documento y su tipo son obligatorios al crear un cobro y van JUNTOS: el
 * cliente rechaza antes de enviar si falta alguno. No puede ser el documento del propio negocio: la API responde `10`.
 */
final readonly class Payer
{
    public function __construct(public string $name, public ?string $document = null, public ?DocumentType $documentType = null, public ?string $email = null, public ?string $phoneNumber = null)
    {
    }
}
