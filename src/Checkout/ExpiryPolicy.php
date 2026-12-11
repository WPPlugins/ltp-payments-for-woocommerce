<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/**
 * Vigencia del código y fecha de vencimiento (FL7, D-3).
 *
 *  - Vigencia: 24 h por defecto, de 1 a 72 h. `code_expires_at` = ahora + vigencia (siempre se envía a Core).
 *  - `due_date` = la fecha de America/Lima de `code_expires_at` MÁS 24 h. Es el último día sin mora: Core cuenta la mora
 *    con la fecha de Lima, y el margen de 24 h cubre errores de zona horaria o de reloj, de modo que nunca corra mora
 *    (con 24 h de vigencia queda a 48 h de la creación). Se calcula en America/Lima de forma EXPLÍCITA, nunca con la zona
 *    del sitio.
 */
final readonly class ExpiryPolicy
{
    public const DEFAULT_HOURS = 24;
    public const MIN_HOURS = 1;
    public const MAX_HOURS = 72;
    /** Horas que se suman a `code_expires_at` antes de tomar la fecha de Lima. */
    public const DUE_DATE_MARGIN_HOURS = 24;
    public const TIMEZONE = 'America/Lima';
    private int $validityHours;
    /**
     * @throws \InvalidArgumentException Si la vigencia está fuera de 1 a 72 h (usa {@see self::clampHours()} para sanear un ajuste).
     */
    public function __construct(private \LTPPayments\WooCommerce\Checkout\Clock $clock, int $validityHours = self::DEFAULT_HOURS)
    {
        if ($validityHours < self::MIN_HOURS || $validityHours > self::MAX_HOURS) {
            throw new \InvalidArgumentException(sprintf('La vigencia debe estar entre %d y %d horas.', self::MIN_HOURS, self::MAX_HOURS));
        }
        $this->validityHours = $validityHours;
    }
    /** Lleva un ajuste del comerciante al rango permitido (1 a 72 h). */
    public static function clampHours(int $hours): int
    {
        return max(self::MIN_HOURS, min(self::MAX_HOURS, $hours));
    }
    public function validityHours(): int
    {
        return $this->validityHours;
    }
    public function schedule(): \LTPPayments\WooCommerce\Checkout\ChargeSchedule
    {
        $lima = new \DateTimeZone(self::TIMEZONE);
        // `setTimestamp` descarta los microsegundos: lo que se guarda y lo que se envía son segundos enteros.
        $now = $this->clock->now();
        $now = $now->setTimestamp($now->getTimestamp());
        $codeExpiresAt = $now->add(new \DateInterval(sprintf('PT%dH', $this->validityHours)))->setTimezone($lima);
        $dueDate = $codeExpiresAt->add(new \DateInterval(sprintf('PT%dH', self::DUE_DATE_MARGIN_HOURS)))->format('Y-m-d');
        return new \LTPPayments\WooCommerce\Checkout\ChargeSchedule($codeExpiresAt, $dueDate);
    }
}
