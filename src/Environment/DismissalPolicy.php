<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * Qué avisos ve un usuario (§9.1-E). Lógica pura: un aviso descartable que el usuario descartó sigue oculto hasta que pasan
 * sus días; los que no se pueden descartar (los que bloquean el cobro) se ven siempre. Descartar un aviso NO oculta otro.
 */
final class DismissalPolicy
{
    /**
     * @param list<Finding> $findings
     * @return list<Finding> Los que debe ver este usuario ahora.
     */
    public function visible(array $findings, \LTPPayments\WooCommerce\Environment\DismissalStore $store, int $userId, \DateTimeImmutable $now): array
    {
        return array_values(array_filter($findings, fn(\LTPPayments\WooCommerce\Environment\Finding $finding): bool => !$this->isDismissed($finding, $store->dismissedUntil($userId, $finding->code), $now)));
    }
    public function isDismissed(\LTPPayments\WooCommerce\Environment\Finding $finding, ?int $dismissedUntil, \DateTimeImmutable $now): bool
    {
        return $finding->dismissibleDays !== null && $dismissedUntil !== null && $dismissedUntil > $now->getTimestamp();
    }
    /** Hasta cuándo queda oculto si se descarta ahora, o `null` si ese aviso no se puede descartar. */
    public function dismissUntil(\LTPPayments\WooCommerce\Environment\Finding $finding, \DateTimeImmutable $now): ?int
    {
        return $finding->dismissibleDays === null ? null : $now->getTimestamp() + $finding->dismissibleDays * 86400;
    }
}
