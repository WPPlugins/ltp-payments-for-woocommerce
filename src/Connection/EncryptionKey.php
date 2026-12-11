<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * La llave de cifrado de 32 bytes con la que se guarda la llave privada. Se deriva del PRIMER secreto disponible, por
 * orden (FL15): constante dedicada, variable de entorno y, como mínimo automático, las *salts* de WordPress.
 *
 * Si el secreto cambia (otras salts, una constante nueva), lo guardado deja de poder descifrarse y el plugin pide
 * reconectar; no se prueba con los demás secretos para no abrir una puerta a ataques de sustitución.
 */
final class EncryptionKey
{
    public const CONSTANT_NAME = 'LATINPAY_ENCRYPTION_KEY';
    public const ENVIRONMENT_NAME = 'LATINPAY_ENCRYPTION_KEY';
    /** Separación de dominio: el mismo secreto en otro contexto daría otra llave. */
    private const DERIVATION_CONTEXT = 'LatinPay-WC-secretbox-v1';
    /** @param list<EncryptionSecret> $secrets En orden de preferencia. */
    public function __construct(private readonly array $secrets)
    {
    }
    /** Constante, variable de entorno y salts de WordPress, en ese orden (WC11). */
    public static function forWordPress(): self
    {
        return new self([new \LTPPayments\WooCommerce\Connection\ReadSecret(\LTPPayments\WooCommerce\Connection\SecretOrigin::Constant, static function (): ?string {
            if (!\defined(self::CONSTANT_NAME)) {
                return null;
            }
            $value = \constant(self::CONSTANT_NAME);
            return is_string($value) ? $value : null;
        }), new \LTPPayments\WooCommerce\Connection\ReadSecret(\LTPPayments\WooCommerce\Connection\SecretOrigin::Environment, static function (): ?string {
            $value = \getenv(self::ENVIRONMENT_NAME);
            return is_string($value) ? $value : null;
        }), new \LTPPayments\WooCommerce\Connection\ReadSecret(\LTPPayments\WooCommerce\Connection\SecretOrigin::Salts, static function (): ?string {
            // VERIFICAR: `wp_salt()` devuelve las claves de wp-config.php o, si siguen con el valor de ejemplo, unas
            // generadas y guardadas en la base de datos; en ambos casos es estable mientras no se cambien.
            if (!\function_exists('wp_salt') && !\function_exists('LTPPaymentsVendor\wp_salt')) {
                return null;
            }
            return \implode('|', [\wp_salt('auth'), \wp_salt('secure_auth'), \wp_salt('logged_in'), \wp_salt('nonce')]);
        })]);
    }
    /** El secreto elegido, o `null` si ninguna fuente tiene uno. */
    private function chosen(): ?\LTPPayments\WooCommerce\Connection\EncryptionSecret
    {
        foreach ($this->secrets as $secret) {
            if ($secret->value() !== null) {
                return $secret;
            }
        }
        return null;
    }
    /** La fuente que se usa ahora (para mostrar «cifrada con las salts de WordPress»), o `null`. */
    public function origin(): ?\LTPPayments\WooCommerce\Connection\SecretOrigin
    {
        return $this->chosen()?->origin();
    }
    /** Los 32 bytes de la llave, o `null` si no hay ningún secreto. */
    public function bytes(): ?string
    {
        $secret = $this->chosen()?->value();
        return $secret === null ? null : self::derive($secret);
    }
    public static function derive(string $secret): string
    {
        return sodium_crypto_generichash($secret, self::DERIVATION_CONTEXT, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
