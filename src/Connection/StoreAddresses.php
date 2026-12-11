<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Las direcciones de ESTA tienda que pide «Conectar» (spec/behavior/08 §2 y §4). Lógica pura: el adaptador de WordPress las
 * arma con `home_url()`, `admin_url()` y `rest_url()`.
 *
 *  - `siteUrl`: el ORIGEN de la tienda (`https://host[:puerto]`, minúsculas, sin ruta ni barra final), el que ve el Portal.
 *  - `homeUrl`: la dirección pública completa (puede llevar ruta), la que se guarda para detectar un clon o una migración
 *    (modo seguro, {@see SiteUrl::same()}).
 *  - `redirectUri`: la página de retorno del administrador (con su nonce de WordPress).
 *  - `webhookUrl`: la ruta REST del receptor, `POST /wp-json/ltp-payments/v1/webhook` (WC6).
 *
 * Las reglas (https, mismo host) las comprueba la `ConnectionConfig` del SDK, no esta clase.
 */
final readonly class StoreAddresses
{
    public function __construct(public string $siteUrl, public string $homeUrl, public string $redirectUri, public string $webhookUrl, public string $platformVersion)
    {
    }
    /** El origen de una dirección: esquema y servidor en minúsculas, y el puerto si no es el de siempre. Sin ruta. */
    public static function originOf(string $url): string
    {
        $parts = \wp_parse_url(trim($url));
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;
        if ($port === 443 && $scheme === 'https' || $port === 80 && $scheme === 'http') {
            $port = null;
        }
        return $scheme . '://' . strtolower($parts['host']) . ($port !== null ? ':' . $port : '');
    }
}
