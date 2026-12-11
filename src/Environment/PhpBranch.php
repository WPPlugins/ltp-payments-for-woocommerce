<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/** Una fila de la tabla de ramas de PHP con la fecha en que termina su soporte de seguridad. */
final readonly class PhpBranch
{
    /**
     * @param string $branch «8.2».
     * @param string $endOfSecurity `YYYY-MM-DD`, último día con soporte de seguridad.
     * @param bool $verified `true` si la fecha se comprobó contra una fuente; `false` si es «de memoria».
     * @param bool $alwaysAnnounced `true` si el aviso sale desde siempre (no solo en los últimos 180 días).
     */
    public function __construct(public string $branch, public string $endOfSecurity, public bool $verified, public bool $alwaysAnnounced = \false)
    {
    }
}
