<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * No se sabe si la operación se procesó: tiempo agotado, corte de conexión, un 5xx de infraestructura o un cuerpo
 * ilegible. Quien recibe esto NO debe asumir que la operación falló.
 *
 * El SDK no reintenta: lanza esto en el primer fallo. En `createReceivable` el cobro puede existir y no se conoce su `id`, así
 * que se repite la llamada con la misma `Idempotency-Key` (`idempotencyKey()`): Core devuelve el cobro ya creado.
 */
final class UncertainResultError extends LatinPayError
{
    public const REASON_HTTP_5XX = 'http_5xx';
    public const REASON_UNREADABLE_BODY = 'unreadable_body';
    public const REASON_TIMEOUT = 'timeout';
    public const REASON_CONNECTION_ERROR = 'connection_error';
    public function __construct(string $message, public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
