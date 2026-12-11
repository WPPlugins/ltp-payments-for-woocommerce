<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * Lo que se sabe del servidor en este momento. Lo arma un adaptador fino de WordPress; `EnvironmentCheck` solo mira
 * estos datos, así que se prueba sin WordPress.
 */
final readonly class EnvironmentFacts
{
    /**
     * @param int $phpVersionId `PHP_VERSION_ID` (80204 para 8.2.4).
     * @param string $wordPressVersion `get_bloginfo('version')`.
     * @param string|null $wooCommerceVersion `WC_VERSION`, o `null` si WooCommerce no está disponible.
     */
    public function __construct(
        public int $phpVersionId,
        public string $wordPressVersion,
        public ?string $wooCommerceVersion,
        public \LTPPayments\WooCommerce\Environment\SodiumSupport $sodium,
        public \DateTimeImmutable $now,
        /** `true` si la llave privada se cifraría con salts guardadas en la base de datos ({@see SaltCheck}). */
        public bool $encryptionSecretInDatabase = \false
    )
    {
    }
    /** «8.2.4», a partir de `PHP_VERSION_ID`. */
    public function phpVersion(): string
    {
        return sprintf('%d.%d.%d', intdiv($this->phpVersionId, 10000), intdiv($this->phpVersionId % 10000, 100), $this->phpVersionId % 100);
    }
    /** «8.2», la rama de PHP. */
    public function phpBranch(): string
    {
        return sprintf('%d.%d', intdiv($this->phpVersionId, 10000), intdiv($this->phpVersionId % 10000, 100));
    }
}
