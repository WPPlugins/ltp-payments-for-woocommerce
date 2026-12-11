<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * El estado del pedido de WooCommerce que le importa a la decisión. Un estado ajeno (de otro plugin) no tiene caso aquí:
 * el adaptador decide qué hacer con él antes de llamar a {@see Decision}.
 */
enum OrderStatus : string
{
    case Pending = 'pending';
    case OnHold = 'on-hold';
    case Processing = 'processing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case Failed = 'failed';
    /** Desde el slug de WooCommerce, con o sin el prefijo `wc-`. `null` si no es uno de los siete. */
    public static function fromSlug(string $slug): ?self
    {
        return self::tryFrom(str_starts_with($slug, 'wc-') ? substr($slug, 3) : $slug);
    }
    /** Esperando el pago: `pending` o `on-hold`. */
    public function isWaiting(): bool
    {
        return $this === self::Pending || $this === self::OnHold;
    }
    /** El pedido ya se pagó (y puede estar entregado): `processing` o `completed`. */
    public function isPaidState(): bool
    {
        return $this === self::Processing || $this === self::Completed;
    }
    /** El pedido ya no espera nada: cancelado, fallido o reembolsado. */
    public function isClosed(): bool
    {
        return $this === self::Cancelled || $this === self::Failed || $this === self::Refunded;
    }
}
