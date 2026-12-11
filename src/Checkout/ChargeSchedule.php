<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/** Las dos fechas que lleva un cobro: cuándo vence el código y el último día sin mora. */
final readonly class ChargeSchedule
{
    /**
     * @param \DateTimeImmutable $codeExpiresAt Cuándo deja de poderse pagar el código, con la hora de America/Lima.
     * @param string $dueDate `YYYY-MM-DD`, fecha de America/Lima.
     */
    public function __construct(public \DateTimeImmutable $codeExpiresAt, public string $dueDate)
    {
    }
    /**
     * `code_expires_at` como instante ISO-8601 con la hora de Lima explícita (`2026-11-18T10:00:00-05:00`).
     *
     * PROVISIONAL (P-4): formato y zona horaria según `03-cobros.md` de la spec del SDK; se comprueba en el entorno de pruebas.
     */
    public function codeExpiresAtText(): string
    {
        return $this->codeExpiresAt->format(\DATE_ATOM);
    }
}
