<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Support;

/**
 * La política de las URL hacia LatinPay (Core y Portal): `https` siempre; `http` solo hacia un host loopback EXACTO
 * (`127.0.0.1`, `::1`/`[::1]`, `localhost`) —el Core simulado y los Portales falsos de desarrollo— o cuando el integrador lo
 * pide con `allowInsecureHttp`. Nunca usuario ni contraseña en la URL (acabarían en registros y en la cabecera `Authorization`).
 *
 * @internal La usan `ClientConfig`, `ConnectionConfig`, el canje y `CurlTransport`.
 */
final class UrlPolicy
{
    /** Comparación exacta (sin mayúsculas): `localhost.`, `127.0.0.2` o `localhost.ejemplo` NO cuentan. */
    private const LOOPBACK_HOSTS = ['127.0.0.1', '::1', '[::1]', 'localhost'];
    public static function isLoopbackHost(string $host): bool
    {
        return in_array(strtolower($host), self::LOOPBACK_HOSTS, \true);
    }
    /**
     * ¿Cumple la política? Exige esquema `http` o `https`, un host y nada de usuario ni contraseña; `http` solo hacia loopback
     * o con `$allowInsecureHttp`.
     */
    public static function isAllowed(string $url, bool $allowInsecureHttp): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || ($parts['host'] ?? '') === '') {
            return \false;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme === 'https') {
            return \true;
        }
        return $scheme === 'http' && ($allowInsecureHttp || self::isLoopbackHost($parts['host']));
    }
    /** El esquema en minúscula (`http`, `https`…) o `''`. */
    public static function scheme(string $url): string
    {
        $scheme = parse_url($url, \PHP_URL_SCHEME);
        return is_string($scheme) ? strtolower($scheme) : '';
    }
}
