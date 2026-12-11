<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * La respuesta no se entiende: un HTTP 4xx fuera del sobre (ruta mal armada, cuerpo demasiado grande…), un 200 sin
 * `codigo_respuesta` o una redirección. Es un error de programación: NO se reintenta.
 */
final class UnexpectedResponseError extends LatinPayError
{
    use RawBodyOutOfDumps;
    private const MAX_REQUEST_ID_LENGTH = 128;
    public readonly ?string $requestId;
    /**
     * @param string|null $rawBody El cuerpo en bruto: se lee con {@see rawBody()} y no sale en volcados ni serializaciones.
     * @param string|null $requestId Valor saneado de `X-Request-Id` si la respuesta lo trajo (solo ASCII imprimible).
     */
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        #[\SensitiveParameter]
        ?string $rawBody = null,
        ?string $requestId = null
    )
    {
        parent::__construct($message);
        $this->keepRawBody($rawBody);
        $this->requestId = self::sanitizeRequestId($requestId);
    }
    private static function sanitizeRequestId(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '' || preg_match('/\A[\x20-\x7E]+\z/', $trimmed) !== 1) {
            return null;
        }
        return substr($trimmed, 0, self::MAX_REQUEST_ID_LENGTH);
    }
}
