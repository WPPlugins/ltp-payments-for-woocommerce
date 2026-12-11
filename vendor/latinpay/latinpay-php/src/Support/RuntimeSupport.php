<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Support;

/**
 * La advertencia sobre la versión de PHP.
 *
 * El piso del SDK es PHP 8.2 CON ADVERTENCIA (decidido el 2026-11-14): 7.4, 8.0 y 8.1 no recibieron el último parche de
 * seguridad, y el soporte de seguridad de 8.2 termina el 2026-12-31. El SDK avisa UNA vez por proceso con
 * `E_USER_DEPRECATED`; el SDK 2.0 subirá el piso.
 */
final class RuntimeSupport
{
    public const MINIMUM_VERSION_ID = 80200;
    public const FIRST_FULLY_SUPPORTED_VERSION_ID = 80300;
    public const PHP_82_SECURITY_END = '2026-12-31';
    /**
     * Los SAPI en que el estado del proceso NO sobrevive entre peticiones (php-fpm, Apache, CGI, el servidor integrado…): PHP es
     * «shared-nothing». Un almacén en memoria no protege de nada ahí.
     */
    private const SAPIS_WITHOUT_STATE_BETWEEN_REQUESTS = ['fpm-fcgi', 'cgi-fcgi', 'fcgi', 'cgi', 'apache2handler', 'apache2filter', 'apache', 'litespeed', 'cli-server', 'isapi', 'nsapi'];
    private static bool $warned = \false;
    /** ¿Este SAPI descarta la memoria del proceso en cada petición? (`php-fpm`, Apache, `php -S`…). */
    public static function keepsNoStateBetweenRequests(string $sapi = \PHP_SAPI): bool
    {
        return in_array($sapi, self::SAPIS_WITHOUT_STATE_BETWEEN_REQUESTS, \true);
    }
    /** El texto de la advertencia que corresponde a esta versión de PHP, o `null` si no hace falta ninguna. */
    public static function noticeFor(int $phpVersionId = \PHP_VERSION_ID): ?string
    {
        if ($phpVersionId < self::MINIMUM_VERSION_ID) {
            return 'Esta versión de PHP no está soportada por el SDK de LatinPay (mínimo 8.2): no recibió el último ' . 'parche de seguridad. Actualiza PHP.';
        }
        if ($phpVersionId < self::FIRST_FULLY_SUPPORTED_VERSION_ID) {
            return sprintf('PHP 8.2: su soporte de seguridad termina el %s. El SDK de LatinPay seguirá funcionando, pero ' . 'conviene actualizar a PHP 8.3 o superior; la versión 2.0 del SDK subirá el mínimo.', self::PHP_82_SECURITY_END);
        }
        return null;
    }
    /**
     * Emite la advertencia una sola vez por proceso.
     *
     * @param callable(string): void|null $emit Para pruebas. Por defecto, `trigger_error(..., E_USER_DEPRECATED)`.
     */
    public static function warnOnce(bool $suppress = \false, int $phpVersionId = \PHP_VERSION_ID, ?callable $emit = null): void
    {
        if ($suppress || self::$warned) {
            return;
        }
        $notice = self::noticeFor($phpVersionId);
        if ($notice === null) {
            return;
        }
        self::$warned = \true;
        if ($emit !== null) {
            $emit($notice);
            return;
        }
        trigger_error($notice, \E_USER_DEPRECATED);
    }
    /** @internal Solo para pruebas. */
    public static function reset(): void
    {
        self::$warned = \false;
    }
}
