<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Los estados pendientes de «Conectar», uno por administrador (por ID de usuario de WordPress), en una sola opción sin
 * autocarga. Un estado vencido (30 min) no se devuelve y se limpia en la siguiente escritura.
 */
final class PendingConnections
{
    public const OPTION = 'ltp_payments_connect_pending';
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\OptionStore $options, private readonly \LTPPayments\WooCommerce\Connection\Clock $clock)
    {
    }
    public function put(int $userId, \LTPPayments\WooCommerce\Connection\PendingConnection $pending): void
    {
        $all = $this->live();
        $all[(string) $userId] = $pending->toArray();
        $this->options->set(self::OPTION, $all);
    }
    /** El estado vigente de ese usuario, o `null` (no hay o venció). */
    public function get(int $userId): ?\LTPPayments\WooCommerce\Connection\PendingConnection
    {
        $pending = \LTPPayments\WooCommerce\Connection\PendingConnection::fromArray($this->all()[(string) $userId] ?? null);
        return $pending === null || $pending->isExpiredAt($this->clock->now()) ? null : $pending;
    }
    /** Lo lee y lo borra: el canje se intenta UNA vez con él. */
    public function take(int $userId): ?\LTPPayments\WooCommerce\Connection\PendingConnection
    {
        $pending = $this->get($userId);
        $this->forget($userId);
        return $pending;
    }
    public function forget(int $userId): void
    {
        $all = $this->live();
        unset($all[(string) $userId]);
        $all === [] ? $this->options->delete(self::OPTION) : $this->options->set(self::OPTION, $all);
    }
    /** @return array<string, mixed> */
    private function all(): array
    {
        $stored = $this->options->get(self::OPTION);
        return is_array($stored) ? $stored : [];
    }
    /** Lo guardado sin lo vencido ni lo ilegible. @return array<string, array<string, string|int>> */
    private function live(): array
    {
        $now = $this->clock->now();
        $live = [];
        foreach ($this->all() as $user => $data) {
            $pending = \LTPPayments\WooCommerce\Connection\PendingConnection::fromArray($data);
            if ($pending !== null && !$pending->isExpiredAt($now)) {
                $live[(string) $user] = $pending->toArray();
            }
        }
        return $live;
    }
}
