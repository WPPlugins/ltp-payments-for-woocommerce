<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * La tabla `ltp_payments_alerts`: los casos de «Requiere atención» (diseño §4.3, F5).
 *
 * DESVIACIÓN del diseño §5 / WC6 («cuatro tablas»): es la quinta. Hace falta porque un caso como «pago sin pedido» no tiene
 * pedido donde guardarse y porque la lista debe leerse de la base local sin recorrer pedidos. Si el equipo prefiere otro
 * soporte, solo cambia {@see AlertLog}.
 *
 *  - `dedupe_key` ÚNICO: un mismo caso (mismo tipo, pedido y pago) no se duplica aunque el aviso se repita.
 *  - `details` guarda solo importes y estados en JSON; nunca datos del pagador.
 */
final class AlertsSchema implements \LTPPayments\WooCommerce\Orders\Schema
{
    public const TABLE = 'ltp_payments_alerts';
    public function key(): string
    {
        return 'alerts';
    }
    public function version(): int
    {
        return 1;
    }
    public function statements(\LTPPayments\WooCommerce\Orders\Database $database): array
    {
        $table = $database->table(self::TABLE);
        $charset = $database->charsetCollate();
        return ["CREATE TABLE {$table} (\n  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n  dedupe_key varchar(191) NOT NULL,\n  kind varchar(40) NOT NULL,\n  order_id bigint(20) unsigned NULL,\n  receivable_id varchar(64) NULL,\n  payment_id varchar(64) NULL,\n  details text NULL,\n  state varchar(10) NOT NULL DEFAULT 'open',\n  created_at datetime NOT NULL,\n  reviewed_at datetime NULL,\n  reviewed_by bigint(20) unsigned NULL,\n  review_note text NULL,\n  PRIMARY KEY  (id),\n  UNIQUE KEY dedupe_key (dedupe_key),\n  KEY state_created (state,created_at),\n  KEY order_kind (order_id,kind)\n) {$charset};"];
    }
    public function tables(\LTPPayments\WooCommerce\Orders\Database $database): array
    {
        return [$database->table(self::TABLE)];
    }
}
