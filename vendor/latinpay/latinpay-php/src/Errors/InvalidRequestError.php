<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * La petición NO se puede armar con lo que dio el integrador (spec/behavior/02, «Errores locales»): un `id` vacío, un texto
 * que no es UTF-8 válido (no se puede codificar a JSON) o una `Idempotency-Key` con un salto de línea o un carácter de control.
 *
 * Se lanza ANTES de enviar nada: no es un resultado incierto y no se reintenta. No valida reglas de negocio ni el formato de la
 * `Idempotency-Key` (eso lo responde Core con `10`). El mensaje es fijo: nombra el campo y nunca reproduce su valor; la causa
 * original, si la hay, va encadenada en `getPrevious()`.
 */
final class InvalidRequestError extends LatinPayError
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
