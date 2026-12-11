<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * Los textos de los avisos de entorno (diseño §9.1-E), en español de origen y con `__()`. Devuelve texto SIN escapar:
 * quien lo imprime lo escapa. Las fechas las formatea quien llama (con `wp_date()` en WordPress).
 */
final class FindingMessages
{
    /** @param \Closure(string): string $formatDate Convierte `YYYY-MM-DD` en una fecha legible en el idioma del sitio. */
    public static function text(\LTPPayments\WooCommerce\Environment\Finding $finding, \Closure $formatDate): string
    {
        $args = $finding->args;
        switch ($finding->code) {
            case \LTPPayments\WooCommerce\Environment\FindingCode::PhpUnsupported:
                /* translators: %s: versión de PHP del servidor. */
                return \sprintf(\__('LTP Payments necesita PHP 8.2 o superior; tu servidor usa %s.', 'ltp-payments-for-woocommerce'), self::arg($args, 'found'));
            case \LTPPayments\WooCommerce\Environment\FindingCode::WordPressUnsupported:
                /* translators: %s: versión de WordPress. */
                return \sprintf(\__('LTP Payments necesita WordPress 6.6 o superior; tu sitio usa %s.', 'ltp-payments-for-woocommerce'), self::arg($args, 'found'));
            case \LTPPayments\WooCommerce\Environment\FindingCode::WooCommerceUnsupported:
                /* translators: %s: versión de WooCommerce. */
                return \sprintf(\__('LTP Payments necesita WooCommerce 8.2 o superior; tu tienda usa %s.', 'ltp-payments-for-woocommerce'), self::arg($args, 'found'));
            case \LTPPayments\WooCommerce\Environment\FindingCode::EncryptionSecretInDatabase:
                return \__('Las claves y salts de wp-config.php no están definidas (o siguen con el texto de ejemplo), así que WordPress usa unas guardadas en la base de datos, la misma donde LatinPay guarda la llave privada cifrada. Define la constante LATINPAY_ENCRYPTION_KEY en wp-config.php (o la variable de entorno del mismo nombre) con un secreto largo y aleatorio, y vuelve a conectar la tienda.', 'ltp-payments-for-woocommerce');
            case \LTPPayments\WooCommerce\Environment\FindingCode::SodiumPolyfillOnly:
                return \__('Activa la extensión sodium de PHP: firmar y verificar es más lento con la emulación de WordPress.', 'ltp-payments-for-woocommerce');
            case \LTPPayments\WooCommerce\Environment\FindingCode::PhpEol:
                $date = $formatDate(self::arg($args, 'date'));
                if (($args['ended'] ?? \false) === \true) {
                    /* translators: 1: rama de PHP, 2: fecha. */
                    return \sprintf(\__('PHP %1$s ya no recibe actualizaciones de seguridad desde el %2$s. Migra a PHP 8.3 o superior.', 'ltp-payments-for-woocommerce'), self::arg($args, 'branch'), $date);
                }
                /* translators: 1: rama de PHP, 2: fecha. */
                return \sprintf(\__('PHP %1$s dejará de recibir actualizaciones de seguridad el %2$s. Migra a PHP 8.3 o superior.', 'ltp-payments-for-woocommerce'), self::arg($args, 'branch'), $date);
        }
    }
    /** @param array<string, string|int|bool> $args */
    private static function arg(array $args, string $name): string
    {
        $value = $args[$name] ?? '';
        return is_bool($value) ? '' : (string) $value;
    }
}
