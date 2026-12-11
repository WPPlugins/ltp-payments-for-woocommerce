<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Orders\Database;
use LTPPayments\WooCommerce\Orders\Schema;
/**
 * Las tres tablas de `Webhooks` (diseño §5):
 *
 *  - `ltp_payments_payments`: el libro por `payment_id` (`succeeded`/`reversed` e importes). Resuelve el orden de los eventos (FL4).
 *  - `ltp_payments_events`: el `EventStore` (eventos ya procesados) y la cola de huérfanos (`pending_link`/`applied`/`ignored`).
 *  - `ltp_payments_nonces`: el `NonceStore`; clave única `(scope, nonce)`, base de la reserva atómica anti-repetición.
 */
final class WebhookSchema implements Schema
{
    public const PAYMENTS = 'ltp_payments_payments';
    public const EVENTS = 'ltp_payments_events';
    public const NONCES = 'ltp_payments_nonces';
    public function key(): string
    {
        return 'webhooks';
    }
    public function version(): int
    {
        return 1;
    }
    public function statements(Database $database): array
    {
        $payments = $database->table(self::PAYMENTS);
        $events = $database->table(self::EVENTS);
        $nonces = $database->table(self::NONCES);
        $charset = $database->charsetCollate();
        return ["CREATE TABLE {$payments} (\n  payment_id varchar(64) NOT NULL,\n  receivable_id varchar(64) NOT NULL,\n  state varchar(16) NOT NULL,\n  subtotal varchar(32) NOT NULL,\n  commission varchar(32) NOT NULL,\n  total varchar(32) NOT NULL,\n  currency char(3) NOT NULL,\n  created_at datetime NOT NULL,\n  updated_at datetime NOT NULL,\n  PRIMARY KEY  (payment_id),\n  KEY receivable_id (receivable_id)\n) {$charset};", "CREATE TABLE {$events} (\n  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n  event_id varchar(128) NOT NULL,\n  event_type varchar(64) NOT NULL DEFAULT '',\n  receivable_id varchar(64) NULL,\n  state varchar(16) NOT NULL,\n  raw_body longtext NULL,\n  created_at datetime NOT NULL,\n  updated_at datetime NOT NULL,\n  PRIMARY KEY  (id),\n  UNIQUE KEY event_id (event_id),\n  KEY receivable_state (receivable_id,state),\n  KEY state_updated (state,updated_at)\n) {$charset};", "CREATE TABLE {$nonces} (\n  scope varchar(191) NOT NULL,\n  nonce varchar(191) NOT NULL,\n  expires_at datetime NOT NULL,\n  PRIMARY KEY  (scope,nonce),\n  KEY expires_at (expires_at)\n) {$charset};"];
    }
    public function tables(Database $database): array
    {
        return [$database->table(self::PAYMENTS), $database->table(self::EVENTS), $database->table(self::NONCES)];
    }
}
