<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * Un aviso de entorno: qué pasa, cuán grave es y si impide cobrar. No lleva texto: lo pone quien lo muestra (con
 * `__()` y `wp_date()`), usando `args`.
 */
final readonly class Finding
{
    /**
     * @param array<string, string|int|bool> $args Valores para el texto del aviso (versión hallada, rama, fecha…).
     * @param int|null $dismissibleDays Días que dura descartarlo, o `null` si no se puede descartar.
     */
    public function __construct(public \LTPPayments\WooCommerce\Environment\FindingCode $code, public \LTPPayments\WooCommerce\Environment\Severity $severity, public bool $blocks, public array $args = [], public ?int $dismissibleDays = null)
    {
    }
}
