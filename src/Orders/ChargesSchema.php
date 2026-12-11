<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * La tabla `ltp_payments_charges` (diseño §5): un cobro por pedido.
 *
 *  - `order_id` ÚNICO: modelo 1 (un pedido nunca tiene una segunda deuda, FL6) y, a la vez, el cerrojo de creación.
 *  - `receivable_id` único y nulo hasta la respuesta de Core.
 *  - `amount` es texto (`350.00`): nunca `float`.
 *  - Fechas en UTC (`DATETIME`); `locked_until` es el cerrojo por pedido con caducidad.
 *  - Sin columna de entorno (C6).
 *  - `fingerprint`: HMAC-SHA256 (hex) de lo que se mandó a Core; no es el dato del pagador y se borra junto con `request_json` (FL10).
 */
final class ChargesSchema implements \LTPPayments\WooCommerce\Orders\Schema
{
    public const TABLE = 'ltp_payments_charges';
    public function key(): string
    {
        return 'charges';
    }
    public function version(): int
    {
        // 2: `state` pasa a varchar(24) (cabe `deletion_scheduled`) y aparece `fingerprint` (huella de la reutilización estricta).
        return 2;
    }
    public function statements(\LTPPayments\WooCommerce\Orders\Database $database): array
    {
        $table = $database->table(self::TABLE);
        $charset = $database->charsetCollate();
        return ["CREATE TABLE {$table} (\n  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n  order_id bigint(20) unsigned NOT NULL,\n  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,\n  session_key varchar(64) NOT NULL DEFAULT '',\n  cart_hash varchar(64) NOT NULL DEFAULT '',\n  merchant_reference varchar(20) NOT NULL,\n  idempotency_key varchar(128) NOT NULL,\n  request_json longtext NULL,\n  receivable_id varchar(64) NULL,\n  lookup_code varchar(64) NULL,\n  payment_url text NULL,\n  amount varchar(32) NOT NULL,\n  currency char(3) NOT NULL,\n  commission_payer varchar(16) NOT NULL DEFAULT 'merchant',\n  fingerprint char(64) NULL,\n  expires_at datetime NOT NULL,\n  state varchar(24) NOT NULL DEFAULT 'creating',\n  locked_until datetime NULL,\n  created_at datetime NOT NULL,\n  updated_at datetime NOT NULL,\n  PRIMARY KEY  (id),\n  UNIQUE KEY order_id (order_id),\n  UNIQUE KEY receivable_id (receivable_id),\n  KEY customer_state (customer_id,state),\n  KEY session_state (session_key,state),\n  KEY state_expires (state,expires_at)\n) {$charset};"];
    }
    public function tables(\LTPPayments\WooCommerce\Orders\Database $database): array
    {
        return [$database->table(self::TABLE)];
    }
}
