<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * Arma los {@see EnvironmentFacts} con los hechos reales de este servidor. Adaptador fino de WordPress: la decisión de qué
 * avisar la toma {@see EnvironmentCheck}, que se prueba sin WordPress.
 */
final class WordPressFacts
{
    public static function collect(): \LTPPayments\WooCommerce\Environment\EnvironmentFacts
    {
        return new \LTPPayments\WooCommerce\Environment\EnvironmentFacts(\PHP_VERSION_ID, (string) \get_bloginfo('version'), \defined('WC_VERSION') ? (string) \constant('WC_VERSION') : null, self::sodium(), new \DateTimeImmutable('now', new \DateTimeZone('UTC')), \LTPPayments\WooCommerce\Environment\SaltCheck::forWordPress());
    }
    /**
     * Nativo si la extensión `sodium` está cargada; emulado si solo existen las funciones (las define `sodium_compat`, que
     * WordPress trae); ausente si no hay ni una cosa ni la otra.
     */
    public static function sodium(): \LTPPayments\WooCommerce\Environment\SodiumSupport
    {
        if (\extension_loaded('sodium')) {
            return \LTPPayments\WooCommerce\Environment\SodiumSupport::Native;
        }
        return \function_exists('sodium_crypto_sign_detached') ? \LTPPayments\WooCommerce\Environment\SodiumSupport::Emulated : \LTPPayments\WooCommerce\Environment\SodiumSupport::Missing;
    }
}
