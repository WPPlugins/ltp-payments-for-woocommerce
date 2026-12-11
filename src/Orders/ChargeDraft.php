<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Money\Money;
/**
 * Lo que se guarda de un cobro ANTES de llamar a Core (FL5): la clave de idempotencia y el cuerpo exacto, para poder repetir
 * la misma petición ante un resultado incierto. El estado inicial siempre es `creating`.
 */
final readonly class ChargeDraft
{
    /**
     * @param int $orderId El ID interno del pedido (único: un cobro por pedido; el índice único es el cerrojo de creación).
     * @param int $customerId El cliente registrado, o 0 si es invitado.
     * @param string $sessionKey La sesión de WooCommerce (para identificar a un invitado).
     * @param string $cartHash El hash del carrito con el que se creó el cobro (§7.7).
     * @param string $requestJson El cuerpo exacto de la petición (`ChargePlan::toJson()`); se purga al confirmar el pago.
     * @param string $commissionPayer Quién paga la comisión; hoy siempre `merchant` (FL9).
     * @param string|null $fingerprint La huella HMAC de lo que se manda a Core; `null` si no hay clave (entonces no se reutiliza).
     */
    public function __construct(public int $orderId, public int $customerId, public string $sessionKey, public string $cartHash, public string $merchantReference, public string $idempotencyKey, public string $requestJson, public Money $amount, public \DateTimeImmutable $expiresAt, public string $commissionPayer = 'merchant', public ?string $fingerprint = null)
    {
    }
}
