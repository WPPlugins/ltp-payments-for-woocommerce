<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/** Dónde se recuerda qué avisos descartó cada usuario (metadatos de usuario en WordPress; en memoria en las pruebas). */
interface DismissalStore
{
    /** Hasta cuándo (segundo UNIX) tiene descartado ese aviso este usuario, o `null` si no lo descartó. */
    public function dismissedUntil(int $userId, \LTPPayments\WooCommerce\Environment\FindingCode $code): ?int;
    public function dismiss(int $userId, \LTPPayments\WooCommerce\Environment\FindingCode $code, int $until): void;
}
