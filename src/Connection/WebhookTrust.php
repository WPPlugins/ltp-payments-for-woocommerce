<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Lo único que hace falta para VERIFICAR avisos de LatinPay: la identidad configurada y las llaves públicas. No incluye la
 * llave privada, así que sigue existiendo tras «Desconectar» (FL14: los cobros pendientes se siguen verificando hasta vencer).
 */
final readonly class WebhookTrust
{
    /**
     * @param string $merchantId El `merchant_id` de la tienda (de «Conectar»).
     * @param string $endpointId El `webhook_id` = `endpoint_id` de la línea 3 del texto firmado v4 (FL2).
     * @param array<string, string> $publicKeys Llaves públicas de LatinPay: `kid` → PEM SPKI.
     */
    public function __construct(public string $merchantId, public string $endpointId, public array $publicKeys)
    {
    }
}
