<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Connection\Clock;
/**
 * El registro de avisos rechazados, con límite: cualquiera puede enviar peticiones a la ruta pública del webhook, y una
 * línea por petición llenaría el registro de WooCommerce.
 *
 *  - Como mucho {@see self::MAX_LINES_PER_MINUTE} líneas por minuto. Las demás se cuentan y, en el primer rechazo del minuto
 *    siguiente, se escribe UNA línea «se omitieron N».
 *  - Los motivos ruidosos ({@see self::ONCE_PER_MINUTE}: `malformed`, `not_connected`) se escriben una sola vez por minuto.
 *
 * El estado vive en un transient (por sitio). Es una cota aproximada: dos peticiones a la vez pueden escribir una línea de
 * más, lo que no importa.
 */
final class RejectionLog
{
    public const TRANSIENT = 'ltp_payments_webhook_rejections';
    public const MAX_LINES_PER_MINUTE = 20;
    public const ONCE_PER_MINUTE = ['malformed', 'not_connected'];
    /**
     * @param \Closure(string): mixed $read Lee el estado (por defecto `get_transient`).
     * @param \Closure(string, array<string, mixed>): void $write Guarda el estado (por defecto `set_transient`, 2 minutos).
     * @param \Closure(string): void $logger Escribe una línea (por defecto `wc_get_logger()->warning`).
     */
    public function __construct(private readonly Clock $clock, private readonly ?\Closure $read = null, private readonly ?\Closure $write = null, private readonly ?\Closure $logger = null)
    {
    }
    public function rejected(int $httpStatus, string $reason): void
    {
        $minute = intdiv($this->clock->now()->getTimestamp(), 60);
        $state = $this->load();
        if ($state['minute'] !== $minute) {
            if ($state['skipped'] > 0) {
                $this->line(sprintf('Se omitieron %d avisos de webhook rechazados más en el minuto anterior.', $state['skipped']));
            }
            $state = ['minute' => $minute, 'count' => 0, 'skipped' => 0, 'seen' => []];
        }
        $noisy = in_array($reason, self::ONCE_PER_MINUTE, \true);
        if ($noisy && in_array($reason, $state['seen'], \true) || $state['count'] >= self::MAX_LINES_PER_MINUTE) {
            $state['skipped']++;
            $this->save($state);
            return;
        }
        $this->line(sprintf('Aviso de webhook rechazado (%d): %s', $httpStatus, $reason));
        $state['count']++;
        if ($noisy) {
            $state['seen'][] = $reason;
        }
        $this->save($state);
    }
    /** @return array{minute: int, count: int, skipped: int, seen: list<string>} */
    private function load(): array
    {
        $read = $this->read ?? static fn(string $name): mixed => \function_exists('get_transient') ? \get_transient($name) : \false;
        $raw = $read(self::TRANSIENT);
        if (!is_array($raw)) {
            return ['minute' => -1, 'count' => 0, 'skipped' => 0, 'seen' => []];
        }
        $seen = [];
        foreach (is_array($raw['seen'] ?? null) ? $raw['seen'] : [] as $reason) {
            if (is_string($reason)) {
                $seen[] = $reason;
            }
        }
        return ['minute' => is_int($raw['minute'] ?? null) ? $raw['minute'] : -1, 'count' => is_int($raw['count'] ?? null) ? $raw['count'] : 0, 'skipped' => is_int($raw['skipped'] ?? null) ? $raw['skipped'] : 0, 'seen' => $seen];
    }
    /** @param array{minute: int, count: int, skipped: int, seen: list<string>} $state */
    private function save(array $state): void
    {
        $write = $this->write ?? static function (string $name, array $value): void {
            if (\function_exists('set_transient')) {
                \set_transient($name, $value, 120);
            }
        };
        $write(self::TRANSIENT, $state);
    }
    private function line(string $message): void
    {
        if ($this->logger !== null) {
            ($this->logger)($message);
            return;
        }
        if (\function_exists('wc_get_logger')) {
            \wc_get_logger()->warning($message, ['source' => 'ltp-payments']);
        }
    }
}
