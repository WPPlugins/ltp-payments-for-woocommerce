<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * La comparación del `site_url` de la conexión con el actual (modo seguro, §6.4). Lógica pura.
 *
 * Dos direcciones son «la misma tienda» si coinciden esquema, servidor (sin distinguir mayúsculas), puerto y ruta (sin
 * barras finales). Un cambio de `http` a `https` o de `www` a sin `www` SÍ cuenta como cambio: Core sigue enviando los
 * avisos a la dirección original, así que es más seguro dejar de cobrar y reconectar que suponer que es la misma tienda.
 */
final class SiteUrl
{
    public static function same(string $stored, string $current): bool
    {
        $a = self::normalize($stored);
        $b = self::normalize($current);
        return $a !== null && $b !== null && $a === $b;
    }
    /** La forma canónica `esquema://servidor[:puerto]/ruta`, o `null` si no es una URL http(s) válida. */
    public static function normalize(string $url): ?string
    {
        $parts = \wp_parse_url(trim($url));
        if (!is_array($parts)) {
            return null;
        }
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        if (!in_array($scheme, ['http', 'https'], \true) || $host === '') {
            return null;
        }
        $port = $parts['port'] ?? null;
        if ($port === 80 && $scheme === 'http' || $port === 443 && $scheme === 'https') {
            $port = null;
        }
        $path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
        return $scheme . '://' . $host . ($port !== null ? ':' . $port : '') . $path;
    }
}
