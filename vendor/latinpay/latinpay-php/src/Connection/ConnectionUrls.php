<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Connection;

/**
 * Las reglas de las URL de la tienda (spec/behavior/08-conexion.md, §2 y §4). Vectores: `spec/vectors/connect.json`.
 *
 *  - `site_url` es un **origen**: `https://host[:puerto]`, en minúsculas, sin usuario, ruta, consulta, fragmento ni barra
 *    final. El Portal lo compara byte a byte, así que el SDK no lo normaliza: lo rechaza.
 *  - `redirect_uri` y `webhook_url` son `https`, del **mismo host** que `site_url`, de hasta 2048 caracteres y sin fragmento.
 */
final class ConnectionUrls
{
    public const MAX_URL_LENGTH = 2048;
    /** `https://` + etiquetas DNS (o IPv4) en minúscula separadas por puntos + `:puerto` opcional, y nada más. */
    private const LABEL = '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?';
    private const SITE_URL_PATTERN = '#^https://(' . self::LABEL . '(?:\.' . self::LABEL . ')*)(?::([0-9]{1,5}))?$#D';
    public static function isValidSiteUrl(string $siteUrl): bool
    {
        if (preg_match(self::SITE_URL_PATTERN, $siteUrl, $parts) !== 1) {
            return \false;
        }
        $port = $parts[2] ?? '';
        return $port === '' || (int) $port >= 1 && (int) $port <= 65535 && $port[0] !== '0';
    }
    /** `https`, del mismo host que `$siteUrl` (que debe ser válido), de hasta 2048 caracteres, sin fragmento ni usuario. */
    public static function isSameHostHttps(string $siteUrl, string $url): bool
    {
        if (!self::isValidSiteUrl($siteUrl) || strlen($url) > self::MAX_URL_LENGTH || str_contains($url, '#') || preg_match('/^[\x21-\x7E]+$/D', $url) !== 1) {
            return \false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return \false;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        return $scheme === 'https' && $host !== '' && $host === parse_url($siteUrl, \PHP_URL_HOST);
    }
}
