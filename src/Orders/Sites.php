<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Los sitios de una instalación de WordPress (uno, o varios en multisitio). Puerto para probar sin WordPress. */
interface Sites
{
    /**
     * Ejecuta la función en el sitio actual o, con `$allSites` y multisitio, una vez en cada sitio de la red (cambiando de
     * sitio por dentro; el prefijo de las tablas y las opciones son de cada sitio).
     *
     * @param \Closure(): void $callback
     */
    public function each(bool $allSites, \Closure $callback): void;
    /** @param \Closure(): void $callback */
    public function inSite(int $blogId, \Closure $callback): void;
    /** ¿El plugin está activado para toda la red? (Un sitio nuevo de la red debe recibir las tablas.) */
    public function networkActive(): bool;
}
