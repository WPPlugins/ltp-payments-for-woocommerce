<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

/**
 * La orden de pago de un cobro: lo que se le muestra al cliente.
 *
 * - `$lookupCode` es EL código que se le entrega al cliente: con él paga en su banco.
 * - `$paymentUrl` es la página pública de pago. Si se muestra un QR, es el de ESTA dirección.
 * - `$qrPayload` (`latinpay://…`) NO es una dirección web: no sirve para el QR del cliente.
 * - `$numericCdp` solo es un identificador; el cliente no lo necesita.
 */
final readonly class PaymentOrder
{
    public function __construct(public string $id, public string $status, public ?string $expiresAt, public ?string $paymentUrl, public string $lookupCode, public ?string $numericCdp, public ?string $qrPayload)
    {
    }
}
