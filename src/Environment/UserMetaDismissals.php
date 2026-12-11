<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/** {@see DismissalStore} sobre los metadatos del usuario: una clave por aviso, así descartar uno no oculta otro. */
final class UserMetaDismissals implements \LTPPayments\WooCommerce\Environment\DismissalStore
{
    public const META_PREFIX = 'ltp_payments_dismissed_';
    public function dismissedUntil(int $userId, \LTPPayments\WooCommerce\Environment\FindingCode $code): ?int
    {
        $value = \get_user_meta($userId, self::META_PREFIX . $code->value, \true);
        return is_numeric($value) ? (int) $value : null;
    }
    public function dismiss(int $userId, \LTPPayments\WooCommerce\Environment\FindingCode $code, int $until): void
    {
        \update_user_meta($userId, self::META_PREFIX . $code->value, $until);
    }
    /** Desinstalar con borrado de datos: quita lo descartado de TODOS los usuarios. */
    public static function deleteAll(): void
    {
        foreach (\LTPPayments\WooCommerce\Environment\FindingCode::cases() as $code) {
            \delete_metadata('user', 0, self::META_PREFIX . $code->value, '', \true);
        }
    }
}
