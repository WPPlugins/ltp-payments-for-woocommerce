<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Settings;

/**
 * El estado del pedido mientras espera el pago (WC4, «estado de espera»).
 *
 * `OnHold` es el recomendado y el de por defecto: WooCommerce cancela solos los pedidos «pendientes de pago» a los 60
 * minutos y un código de LatinPay vive 24 h por defecto. `Pending` se ofrece para quien gestiona el estado por su cuenta y
 * asume ese riesgo.
 */
enum WaitingStatus : string
{
    case OnHold = 'on-hold';
    case Pending = 'pending';
    public static function fromSetting(mixed $value): self
    {
        return is_string($value) ? self::tryFrom($value) ?? self::OnHold : self::OnHold;
    }
}
