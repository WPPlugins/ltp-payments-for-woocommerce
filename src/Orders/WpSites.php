<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** {@see Sites} sobre las funciones de multisitio de WordPress. Adaptador fino. */
final class WpSites implements \LTPPayments\WooCommerce\Orders\Sites
{
    private const PAGE_SIZE = 100;
    /** @param string $mainFile La ruta del archivo principal del plugin (para saber si está activo en toda la red). */
    public function __construct(private readonly string $mainFile = '')
    {
    }
    public function each(bool $allSites, \Closure $callback): void
    {
        if (!$allSites || !\is_multisite()) {
            $callback();
            return;
        }
        // VERIFICAR: `get_sites()` con `number` y `offset` (la consulta usa 100 por defecto) y el cambio de sitio con `switch_to_blog()`.
        $offset = 0;
        do {
            $ids = \get_sites(['fields' => 'ids', 'number' => self::PAGE_SIZE, 'offset' => $offset]);
            foreach (is_array($ids) ? $ids : [] as $id) {
                $this->inSite((int) $id, $callback);
            }
            $offset += self::PAGE_SIZE;
        } while (is_array($ids) && count($ids) === self::PAGE_SIZE);
    }
    public function inSite(int $blogId, \Closure $callback): void
    {
        if (!\is_multisite()) {
            $callback();
            return;
        }
        \switch_to_blog($blogId);
        try {
            $callback();
        } finally {
            \restore_current_blog();
        }
    }
    public function networkActive(): bool
    {
        if (!\is_multisite() || $this->mainFile === '') {
            return \false;
        }
        if (!\function_exists('is_plugin_active_for_network') && !\function_exists('LTPPaymentsVendor\is_plugin_active_for_network')) {
            require_once \ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return \is_plugin_active_for_network(\plugin_basename($this->mainFile));
    }
}
