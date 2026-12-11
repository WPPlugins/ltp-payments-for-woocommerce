<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** El aviso de vencimiento de la credencial: a 30 y a 7 días (DECISIONES P4). */
enum ExpiryWarning : string
{
    case None = 'none';
    /** Faltan 30 días o menos. */
    case Soon = 'soon';
    /** Faltan 7 días o menos. */
    case Imminent = 'imminent';
    public const SOON_DAYS = 30;
    public const IMMINENT_DAYS = 7;
    public static function forDays(?int $daysToExpiry): self
    {
        return match (\true) {
            $daysToExpiry === null => self::None,
            $daysToExpiry <= self::IMMINENT_DAYS => self::Imminent,
            $daysToExpiry <= self::SOON_DAYS => self::Soon,
            default => self::None,
        };
    }
}
