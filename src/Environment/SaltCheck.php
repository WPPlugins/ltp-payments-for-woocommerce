<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * ¿El secreto con el que se cifra la llave privada sale de la BASE DE DATOS? (FL15, WC11)
 *
 * Sin `LATINPAY_ENCRYPTION_KEY` (constante o variable de entorno), la llave se cifra con las *salts* de WordPress. Pero
 * `wp_salt()` solo usa las constantes de `wp-config.php` si están definidas, no vacías, no son el texto de ejemplo
 * («put your unique phrase here») y no se repiten entre sí; si no, usa unas generadas y GUARDADAS EN LA BASE (opciones
 * `auth_key`, `auth_salt`…). Entonces la llave cifrada y el secreto que la descifra viven en el mismo sitio: quien lea la
 * base (una copia de seguridad, una inyección SQL) tiene las dos.
 *
 * Lógica pura: recibe cómo leer las constantes y la variable de entorno. Esta carpeta no depende de `Connection`, así que el
 * nombre de la constante se repite aquí (es el de `Connection\EncryptionKey::CONSTANT_NAME`; lo fija una prueba).
 */
final class SaltCheck
{
    public const DEDICATED = 'LATINPAY_ENCRYPTION_KEY';
    /** Las ocho que lee `wp_salt('auth' | 'secure_auth' | 'logged_in' | 'nonce')`. */
    public const SALT_CONSTANTS = ['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'];
    public const DEFAULT_PHRASE = 'put your unique phrase here';
    /**
     * @param \Closure(string): mixed $constant El valor de la constante, o `null` si no está definida.
     * @param mixed $environment El valor de la variable de entorno `LATINPAY_ENCRYPTION_KEY` (`getenv()`: `false` si no hay).
     */
    public static function secretComesFromDatabase(\Closure $constant, mixed $environment): bool
    {
        if (self::filled($constant(self::DEDICATED)) || self::filled($environment)) {
            return \false;
        }
        $values = [];
        foreach (self::SALT_CONSTANTS as $name) {
            $value = $constant($name);
            if (!self::filled($value) || $value === self::DEFAULT_PHRASE) {
                return \true;
            }
            $values[] = (string) $value;
        }
        // `wp_salt()` descarta los valores repetidos entre constantes (como el texto de ejemplo copiado en todas).
        return count(array_unique($values)) !== count($values);
    }
    /** Lo de este sitio, con las constantes y la variable de entorno reales. */
    public static function forWordPress(): bool
    {
        return self::secretComesFromDatabase(static fn(string $name): mixed => \defined($name) ? \constant($name) : null, \getenv(self::DEDICATED));
    }
    private static function filled(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
