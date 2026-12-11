<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Responses;

/**
 * El sobre `{codigo_respuesta, descripcion_respuesta, data}` de una respuesta de ÉXITO (`00`).
 * Las demás respuestas no llegan aquí: se convierten en un error tipado de `Errors/`.
 */
final readonly class ApiEnvelope
{
    /**
     * @param array<string, mixed>|null $data El `data` ya decodificado.
     */
    public function __construct(public string $code, public string $description, public ?array $data, public int $httpStatus, public ?RateLimitInfo $rateLimit, public bool $replayed, public string $rawBody, public ?string $requestId = null)
    {
    }
}
