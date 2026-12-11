<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * La API respondió con un `codigo_respuesta` de negocio distinto de éxito.
 *
 * Se decide SIEMPRE por el código, nunca por el texto (`getMessage()` es la `descripcion_respuesta`, solo para mostrar).
 */
class ApiError extends LatinPayError
{
    use RawBodyOutOfDumps;
    /** Código de la API → clase de error (spec/behavior/02-respuestas-y-errores.md). */
    private const BY_CODE = [ValidationError::CODE => ValidationError::class, MissingFieldsError::CODE => MissingFieldsError::class, NotFoundError::CODE => NotFoundError::class, AlreadyPaidError::CODE => AlreadyPaidError::class, OperationInProgressError::CODE => OperationInProgressError::class, CodeExpiredError::CODE => CodeExpiredError::class, AuthenticationError::CODE => AuthenticationError::class, PermissionError::CODE => PermissionError::class, RateLimitedError::CODE => RateLimitedError::class, InternalError::CODE => InternalError::class];
    /**
     * @param mixed       $details El `data` de la respuesta (en un `10`, un mapa campo → mensaje).
     * @param string|null $rawBody El cuerpo en bruto: se lee con {@see rawBody()} y no sale en volcados ni serializaciones.
     */
    public function __construct(
        public readonly string $apiCode,
        string $description,
        public readonly mixed $details = null,
        #[\SensitiveParameter]
        ?string $rawBody = null
    )
    {
        parent::__construct($description);
        $this->keepRawBody($rawBody);
    }
    /**
     * La clase de error que corresponde a un código de negocio. Un código que el SDK no conoce da {@see UnknownCodeError}.
     *
     * @return class-string<ApiError>
     */
    public static function classFor(string $apiCode): string
    {
        return self::BY_CODE[$apiCode] ?? UnknownCodeError::class;
    }
}
