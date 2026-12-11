<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * Las fechas de las tablas propias: texto `Y-m-d H:i:s` en UTC (columnas `DATETIME`). Ese formato se ordena y se compara
 * como texto, igual en MySQL, MariaDB y SQLite. Nunca se guarda la hora local del sitio.
 */
final class Timestamp
{
    public static function format(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    public static function parse(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }
}
