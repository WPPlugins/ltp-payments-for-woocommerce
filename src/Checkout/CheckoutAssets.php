<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/**
 * Logo y hoja de estilos del método de pago en el checkout (bloques y clásico): `assets/css/checkout.css` y
 * `assets/images/`. Una sola fuente de URLs para que las dos variantes del checkout se vean igual.
 */
final class CheckoutAssets
{
    public const STYLE_HANDLE = 'ltp-payments-checkout';
    public const VERSION = '0.4.3';
    /** URL pública de un archivo del plugin (`assets/...`), o '' fuera de WordPress. */
    public static function url(string $path): string
    {
        if (!function_exists('plugins_url')) {
            return '';
        }
        return plugins_url(ltrim($path, '/'), dirname(__DIR__, 2) . '/ltp-payments-for-woocommerce.php');
    }
    public static function logoUrl(): string
    {
        return self::url('assets/images/latinpay-logo.png');
    }
    public static function register(): void
    {
        if (function_exists('add_action')) {
            add_action('wp_enqueue_scripts', [self::class, 'enqueueOnCheckout']);
        }
    }
    /** Solo en la página de checkout (por bloques o clásica): el resto de la tienda no carga nada de LatinPay. */
    public static function enqueueOnCheckout(): void
    {
        if (function_exists('is_checkout') && is_checkout()) {
            self::enqueueStyle();
        }
    }
    public static function enqueueStyle(): void
    {
        if (function_exists('wp_enqueue_style')) {
            wp_enqueue_style(self::STYLE_HANDLE, self::url('assets/css/checkout.css'), [], self::VERSION);
        }
    }
}
