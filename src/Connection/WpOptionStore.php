<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * {@see OptionStore} sobre `get_option`/`update_option`. Adaptador fino: no tiene lógica. Las opciones se guardan SIN
 * autocarga (`autoload = false`) para que la llave cifrada y el registro de la conexión no viajen en cada petición.
 */
final class WpOptionStore implements \LTPPayments\WooCommerce\Connection\OptionStore
{
    public function get(string $name): mixed
    {
        return \get_option($name, null);
    }
    public function set(string $name, mixed $value): void
    {
        \update_option($name, $value, \false);
    }
    public function delete(string $name): void
    {
        \delete_option($name);
    }
}
