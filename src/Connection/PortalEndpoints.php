<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Las direcciones del Portal Comercio para «Conectar con LatinPay»: la pantalla `/conectar` (navegador) y el backend del canje
 * (servidor a servidor). Es el ÚNICO sitio del plugin donde están (C6: sin selector de entorno, fijas en el código).
 *
 * Solo para desarrollo, se pueden sobrescribir con DOS constantes de `wp-config.php`, que tienen que estar las dos:
 *
 *     define('LATINPAY_DEV_PORTAL_URL', 'https://portal.qas.ejemplo');      // NUNCA EN PRODUCCIÓN
 *     define('LATINPAY_DEV_PORTAL_API_URL', 'https://api.qas.ejemplo');     // NUNCA EN PRODUCCIÓN
 *
 * Con ellas el plugin entra en «modo desarrollo»: acepta `http` (un Portal y un Core locales), lee las llaves públicas de
 * desarrollo ({@see LatinPayKeys}) y muestra un aviso permanente en el administrador. Nunca se definen en una tienda real.
 */
final readonly class PortalEndpoints
{
    /** Dominio de producción de la pantalla `/conectar` (`ltp_portalcomercio`; en QAS es `qaspanel.latinpay.pe`). */
    public const PORTAL_URL = 'https://panel.latinpay.pe';
    /** Dominio de producción de `ltp-portal-api` (canje `POST /api/v1/connect/token`; en QAS es `qasapi.latinpay.pe`). */
    public const PORTAL_API_URL = 'https://api.latinpay.pe';
    public const DEV_PORTAL_URL = 'LATINPAY_DEV_PORTAL_URL';
    public const DEV_PORTAL_API_URL = 'LATINPAY_DEV_PORTAL_API_URL';
    private function __construct(
        public string $portalUrl,
        public string $portalApiUrl,
        /** `true` solo con las dos constantes de desarrollo definidas. */
        public bool $development
    )
    {
    }
    public static function production(): self
    {
        return new self(self::PORTAL_URL, self::PORTAL_API_URL, \false);
    }
    /**
     * @param array<string, mixed> $constants Los valores de las constantes `LATINPAY_DEV_PORTAL_*` que existan.
     */
    public static function fromConstants(array $constants): self
    {
        $portal = self::text($constants[self::DEV_PORTAL_URL] ?? null);
        $api = self::text($constants[self::DEV_PORTAL_API_URL] ?? null);
        // Las dos o ninguna: con una sola, una conexión mezclaría el Portal de un entorno con el canje de otro.
        return $portal !== null && $api !== null ? new self($portal, $api, \true) : self::production();
    }
    public static function fromWordPress(): self
    {
        $constants = [];
        foreach ([self::DEV_PORTAL_URL, self::DEV_PORTAL_API_URL] as $name) {
            if (\defined($name)) {
                $constants[$name] = \constant($name);
            }
        }
        return self::fromConstants($constants);
    }
    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
