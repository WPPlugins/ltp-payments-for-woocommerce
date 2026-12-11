<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * Las comprobaciones de entorno del diseño §9.1-E, como lógica pura: recibe `EnvironmentFacts` y devuelve hallazgos.
 *
 * Qué NO hace: no hay hallazgo de «PHP sin parche» (D-11 descartada: el piso es PHP 8.2 o superior y nada más) ni se
 * consulta a ningún tercero para obtener fechas. Y no renderiza nada: eso lo hace el adaptador de WordPress.
 *
 * Quién bloquea el cobro: PHP < 8.2, WordPress < 6.6 y WooCommerce < 8.2. El fin de vida de PHP y sodium emulado solo
 * avisan.
 */
final class EnvironmentCheck
{
    public const MIN_PHP_VERSION_ID = 80200;
    public const MIN_WORDPRESS = '6.6';
    public const MIN_WOOCOMMERCE = '8.2';
    /** Una rama que no es la 8.2 se anuncia desde 180 días antes de su fin. */
    public const EOL_ANNOUNCE_DAYS = 180;
    /** Días que dura descartar un aviso descartable. */
    public const DISMISS_DAYS = 30;
    /** Cuándo se revisó la tabla de ramas (diseño §9.1-A, «datos consultados el 2026-11-16»). */
    public const BRANCH_TABLE_REVIEWED_ON = '2026-11-16';
    /**
     * Fin del soporte de seguridad por rama. Solo la fecha de la 8.2 está verificada (`DECISIONES.md` R5 y
     * `RuntimeSupport.php`); las de 8.3, 8.4 y 8.5 son DE MEMORIA y hay que comprobarlas contra php.net/supported-versions
     * antes de publicar (VERIFICAR). El plugin no consulta a terceros: esta tabla se actualiza en cada versión del plugin.
     *
     * @return list<PhpBranch>
     */
    public static function branches(): array
    {
        return [new \LTPPayments\WooCommerce\Environment\PhpBranch('8.2', '2026-12-31', verified: \true, alwaysAnnounced: \true), new \LTPPayments\WooCommerce\Environment\PhpBranch('8.3', '2027-12-31', verified: \false), new \LTPPayments\WooCommerce\Environment\PhpBranch('8.4', '2028-12-31', verified: \false), new \LTPPayments\WooCommerce\Environment\PhpBranch('8.5', '2029-12-31', verified: \false)];
    }
    /**
     * Los hallazgos de este entorno, en un orden estable: PHP, fin de vida, sodium, WordPress, WooCommerce y secreto de cifrado.
     *
     * @return list<Finding>
     */
    public function run(\LTPPayments\WooCommerce\Environment\EnvironmentFacts $facts): array
    {
        $findings = [];
        if ($facts->phpVersionId < self::MIN_PHP_VERSION_ID) {
            $findings[] = new \LTPPayments\WooCommerce\Environment\Finding(\LTPPayments\WooCommerce\Environment\FindingCode::PhpUnsupported, \LTPPayments\WooCommerce\Environment\Severity::Error, blocks: \true, args: ['found' => $facts->phpVersion(), 'required' => '8.2']);
        } else {
            $eol = $this->phpEndOfLife($facts);
            if ($eol !== null) {
                $findings[] = $eol;
            }
        }
        if ($facts->sodium === \LTPPayments\WooCommerce\Environment\SodiumSupport::Emulated) {
            $findings[] = new \LTPPayments\WooCommerce\Environment\Finding(\LTPPayments\WooCommerce\Environment\FindingCode::SodiumPolyfillOnly, \LTPPayments\WooCommerce\Environment\Severity::Warning, blocks: \false, dismissibleDays: self::DISMISS_DAYS);
        }
        // SodiumSupport::Missing no genera hallazgo aquí: sin las funciones de sodium la guardia de arranque
        // (ltp-payments-for-woocommerce.php) ni siquiera carga `src/`, así que esta lógica no llega a ejecutarse.
        if (!self::versionAtLeast($facts->wordPressVersion, self::MIN_WORDPRESS)) {
            $findings[] = new \LTPPayments\WooCommerce\Environment\Finding(\LTPPayments\WooCommerce\Environment\FindingCode::WordPressUnsupported, \LTPPayments\WooCommerce\Environment\Severity::Error, blocks: \true, args: ['found' => $facts->wordPressVersion, 'required' => self::MIN_WORDPRESS]);
        }
        if ($facts->wooCommerceVersion === null || !self::versionAtLeast($facts->wooCommerceVersion, self::MIN_WOOCOMMERCE)) {
            $findings[] = new \LTPPayments\WooCommerce\Environment\Finding(\LTPPayments\WooCommerce\Environment\FindingCode::WooCommerceUnsupported, \LTPPayments\WooCommerce\Environment\Severity::Error, blocks: \true, args: ['found' => $facts->wooCommerceVersion ?? '', 'required' => self::MIN_WOOCOMMERCE]);
        }
        if ($facts->encryptionSecretInDatabase) {
            $findings[] = new \LTPPayments\WooCommerce\Environment\Finding(\LTPPayments\WooCommerce\Environment\FindingCode::EncryptionSecretInDatabase, \LTPPayments\WooCommerce\Environment\Severity::Warning, blocks: \false, dismissibleDays: self::DISMISS_DAYS);
        }
        return $findings;
    }
    /**
     * ¿Algún hallazgo impide ofrecer el método de pago?
     *
     * @param list<Finding> $findings
     */
    public static function blocks(array $findings): bool
    {
        foreach ($findings as $finding) {
            if ($finding->blocks) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * El aviso de fin de vida (§9.1-E, 3). La fecha se compara en UTC y por días: el último día de soporte todavía
     * «dejará de recibir»; el día siguiente «ya no recibe». Nunca bloquea.
     */
    private function phpEndOfLife(\LTPPayments\WooCommerce\Environment\EnvironmentFacts $facts): ?\LTPPayments\WooCommerce\Environment\Finding
    {
        $branch = null;
        foreach (self::branches() as $candidate) {
            if ($candidate->branch === $facts->phpBranch()) {
                $branch = $candidate;
                break;
            }
        }
        if ($branch === null) {
            return null;
            // una rama que la tabla no conoce (más nueva): sin aviso.
        }
        $utc = new \DateTimeZone('UTC');
        $today = $facts->now->setTimezone($utc)->format('Y-m-d');
        $ended = $today > $branch->endOfSecurity;
        if (!$branch->alwaysAnnounced) {
            $announceFrom = (new \DateTimeImmutable($branch->endOfSecurity, $utc))->modify(sprintf('-%d days', self::EOL_ANNOUNCE_DAYS))->format('Y-m-d');
            if ($today < $announceFrom) {
                return null;
            }
        }
        return new \LTPPayments\WooCommerce\Environment\Finding(\LTPPayments\WooCommerce\Environment\FindingCode::PhpEol, $ended ? \LTPPayments\WooCommerce\Environment\Severity::Error : \LTPPayments\WooCommerce\Environment\Severity::Warning, blocks: \false, args: ['branch' => $branch->branch, 'date' => $branch->endOfSecurity, 'ended' => $ended], dismissibleDays: self::DISMISS_DAYS);
    }
    /**
     * Compara solo la parte numérica: «6.6-RC2» cuenta como 6.6 (una versión candidata del piso ya lo cumple). Una
     * versión que no empieza por números no se puede comparar y se considera no soportada.
     */
    private static function versionAtLeast(string $version, string $minimum): bool
    {
        if (preg_match('/^\d+(?:\.\d+)*/', $version, $matches) !== 1) {
            return \false;
        }
        return version_compare($matches[0], $minimum, '>=');
    }
}
